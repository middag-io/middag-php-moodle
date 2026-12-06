<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use LogicException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * A booted product renders Inertia through the framework's listener and the
 * configuration MoodleBootstrap binds: the controller returns the page
 * unconverted, a first visit gets Moodle's layout, an Inertia redirect
 * resolves the product's own route, and a page of a sub-request is refused.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
#[CoversClass(MoodleInertiaBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class InertiaThroughKernelTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['USER'] ??= (object) ['id' => 7, 'email' => '', 'auth' => 'manual'];

        $GLOBALS['OUTPUT'] = new class {
            public function header(): string
            {
                return '<moodle-header>';
            }

            public function footer(): string
            {
                return '<moodle-footer>';
            }
        };

        $GLOBALS['PAGE'] = new class {
            public object $requires;

            public function __construct()
            {
                $this->requires = new class {
                    /** @var list<array{string, string}> */
                    public array $amd = [];

                    public function js_call_amd(string $module, string $function): void
                    {
                        $this->amd[] = [$module, $function];
                    }

                    public function css(string $sheet): void {}
                };
            }
        };

        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder): void {
                $builder->register(InertiaPageController::class, InertiaPageController::class)
                    ->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
            },
            routes: [
                'inertia_page' => ['/inertia', [InertiaPageController::class, 'page']],
                'inertia_go' => ['/inertia-go', [InertiaPageController::class, 'go']],
                'inertia_nested' => ['/inertia-nested', [InertiaPageController::class, 'nested']],
            ],
        );
    }

    #[Test]
    public function aFirstVisitIsTheMountInsideMoodlesLayout(): void
    {
        $this->runAsProductA('/inertia');

        $html = (string) ProductAKernel::handleReturning('/local/producta/index.php')->getContent();

        self::assertStringStartsWith('<moodle-header>', $html);
        self::assertStringEndsWith('<moodle-footer>', $html);
        self::assertStringContainsString('&quot;Dashboard&quot;', htmlspecialchars($html));
        self::assertSame([['local_producta/inertia_app', 'init']], $GLOBALS['PAGE']->requires->amd ?? null);
    }

    #[Test]
    public function anInertiaVisitIsJson(): void
    {
        $this->runAsProductA('/inertia');
        $_SERVER['HTTP_X_INERTIA'] = 'true';

        $response = ProductAKernel::handleReturning('/local/producta/index.php');
        $page = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('Dashboard', $page['component']);
        self::assertSame(1, $page['props']['n']);
        // The host provider's shared props reach the page, resolved.
        self::assertSame('7', $page['props']['auth']['id'] ?? null);
        self::assertArrayHasKey('navigation', $page['props']);
        self::assertArrayHasKey('locale', $page['props']);
    }

    #[Test]
    public function anInertiaRedirectResolvesTheProductsRoute(): void
    {
        $this->runAsProductA('/inertia-go');
        // The product's router generates the route the page redirects to.
        ProductAKernel::routing()->register('inertia_page', '/inertia', InertiaPageController::class, 'page');

        $response = ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertSame(303, $response->getStatusCode());
        self::assertStringEndsWith('/inertia', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function aPageOfASubRequestIsRefused(): void
    {
        $this->runAsProductA('/inertia-nested');

        $response = ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertSame('refused', $response->getContent());
    }
}

/**
 * @internal
 */
final class InertiaPageController extends AbstractController
{
    /** The Moodle page setup is not under test here. */
    public function handle(): void {}

    #[Auth(login: false)]
    public function page(): InertiaResponse
    {
        return $this->inertia('Dashboard', ['n' => 1]);
    }

    #[Auth(login: false)]
    public function go(): RedirectResponse
    {
        return $this->inertiaRedirect('inertia_page');
    }

    #[Auth(login: false)]
    public function nested(): Response
    {
        try {
            ProductAKernel::get(HttpKernelFactory::KERNEL_ID)
                ->handle(Request::create('/inertia'), HttpKernelInterface::SUB_REQUEST, false);
        } catch (LogicException) {
            return new Response('refused');
        }

        return new Response('converted');
    }
}
