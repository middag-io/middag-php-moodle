<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Controller\AbstractApiController as FrameworkApiController;
use Middag\Framework\Http\Controller\AbstractController as FrameworkController;
use Middag\Framework\Http\Controller\ApiResponses;
use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Tests\Architecture\SourceFiles;
use Middag\Moodle\Tests\Http\Routing\Fixture\BasesPageController;
use Middag\Moodle\Tests\Http\Routing\Fixture\RoutedKernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What the two controller bases are: the page base extends the framework's
 * base and adds the Moodle page, forms and enrolment check; the API base is
 * the page base with the framework's `ApiResponses`. Neither has
 * `getService()`, and `redirectToRoute()` is the framework's, generating
 * through the router of the container with the `_plugin_base` of the route.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
#[CoversClass(AbstractApiController::class)]
#[RunTestsInSeparateProcesses]
final class ControllerBasesContractTest extends RoutedKernelTestCase
{
    use SourceFiles;

    #[Test]
    public function thePageBaseExtendsTheFrameworkBase(): void
    {
        self::assertTrue(is_subclass_of(AbstractController::class, FrameworkController::class));
        self::assertTrue(is_subclass_of(AbstractController::class, MoodleControllerInterface::class));
    }

    #[Test]
    public function theApiBaseIsThePageBaseWithTheFrameworksApiResponses(): void
    {
        self::assertTrue(is_subclass_of(AbstractApiController::class, AbstractController::class));
        self::assertFalse(is_subclass_of(AbstractApiController::class, FrameworkApiController::class));
        self::assertContains(ApiResponses::class, array_keys(class_uses(AbstractApiController::class) ?: []));
    }

    #[Test]
    #[DataProvider('inheritedHelpers')]
    public function theHelperIsTheFrameworksOwn(string $method): void
    {
        self::assertSame(FrameworkController::class, (new ReflectionMethod(AbstractController::class, $method))->getDeclaringClass()->getName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inheritedHelpers(): iterable
    {
        foreach (['redirectToRoute', 'generateUrl', 'redirectBack', 'flash', 'createNotFoundException', 'setContainer', 'container', 'isInertiaRequest', 'inertiaLocation', 'inertiaRedirect'] as $method) {
            yield $method => [$method];
        }
    }

    #[Test]
    public function noBaseHasGetService(): void
    {
        self::assertFalse(method_exists(AbstractController::class, 'getService'));
        self::assertFalse(method_exists(AbstractApiController::class, 'getService'));
    }

    #[Test]
    public function theApiBaseReadsTheContainerAsTheFrameworkDoes(): void
    {
        $reflection = new ReflectionClass(AbstractApiController::class);

        self::assertSame(FrameworkController::class, $reflection->getMethod('container')->getDeclaringClass()->getName());
    }

    #[Test]
    public function theBaseSubscribesToTheRouterAndTheFormRendererRegistry(): void
    {
        $services = AbstractController::getSubscribedServices();

        self::assertArrayHasKey(UrlGeneratorInterface::class, $services);
        self::assertArrayHasKey(RendererRegistry::class, $services);
    }

    #[Test]
    public function redirectToRouteGeneratesThroughTheRouterOfTheContainer(): void
    {
        $this->install([BasesPageController::class]);

        $response = $this->serve('/bases/go');

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/local/producta/index.php/bases/target/5', $response->headers->get('Location'));
        self::assertSame('target 5', $this->serve('/bases/target/5')->getContent());
    }

    #[Test]
    public function redirectToRouteKeepsThePluginBaseOfTheRoute(): void
    {
        $this->install(
            [BasesPageController::class],
            static function (RouterInterface $router): void {
                $router->getRoutes()->get('bases_target')?->setDefault('_plugin_base', '/local/other/index.php');
            },
        );

        $response = $this->serve('/bases/go');

        self::assertSame('/local/other/index.php/bases/target/5', $response->headers->get('Location'));
    }

    #[Test]
    public function aRedirectToAnUnknownRouteIsAnErrorNotAFallbackUrl(): void
    {
        $this->install([BasesPageController::class], static function (RouterInterface $router): void {
            $router->getRoutes()->remove('bases_target');
        });

        self::assertSame(500, $this->serve('/bases/go')->getStatusCode());
    }

    #[Test]
    public function theSourceKeepsNoGetServiceNoFallbackRouteAndNoErrorCode(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match("/registerDefaultRoutes|route_not_found|'\\/404'|try_routes|error_code|getService\\(/", self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
