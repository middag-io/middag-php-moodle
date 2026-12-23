<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing;

use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Http\Routing\MoodleUrlResolver;
use Middag\Ui\Routing\Contract\UrlResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The contract's URL seam on a Moodle host: a route name in, a root-relative
 * URL out, through the plugin's router.
 *
 * @internal
 */
#[CoversClass(MoodleUrlResolver::class)]
final class MoodleUrlResolverTest extends TestCase
{
    #[Test]
    public function itImplementsTheContractSeam(): void
    {
        self::assertInstanceOf(UrlResolverInterface::class, new MoodleUrlResolver($this->router()));
    }

    #[Test]
    public function itAsksTheRouterForTheRouteAndItsParameters(): void
    {
        $router = $this->createMock(RouterInterface::class);
        $router->expects(self::once())
            ->method('generateUrl')
            ->with('admin_connectors_edit_page', ['id' => 7], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('/local/middag/index.php/admin/connectors/7/edit');

        $url = (new MoodleUrlResolver($router))->url('admin_connectors_edit_page', ['id' => 7]);

        self::assertSame('/local/middag/index.php/admin/connectors/7/edit', $url);
    }

    /**
     * Root-relative, never absolute: a client shell reads an `http(s)` href as
     * a link that leaves the app and never lets the SPA router take the click.
     */
    #[Test]
    public function itAnswersALocalUrlWhenTheRouterReturnsAnAbsoluteOne(): void
    {
        global $CFG;
        $CFG ??= new stdClass();
        $previous = $CFG->wwwroot ?? null;
        $CFG->wwwroot = 'https://moodle.test';

        $url = (new MoodleUrlResolver($this->router('https://moodle.test/local/middag/index.php/admin/connectors')))
            ->url('admin_connectors_index');

        if ($previous === null) {
            unset($CFG->wwwroot);
        } else {
            $CFG->wwwroot = $previous;
        }

        self::assertSame('/local/middag/index.php/admin/connectors', $url);
    }

    /**
     * A site in a subdirectory (`https://moodle.example/moodle`): the URL keeps
     * the subdirectory, once, whatever form the router answers in.
     */
    #[Test]
    #[DataProvider('routerAnswersOfASubdirectorySite')]
    public function aSiteInASubdirectoryKeepsItOnce(string $answer, string $expected): void
    {
        self::assertSame($expected, $this->resolvedOn('https://moodle.example/moodle', $this->router($answer)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routerAnswersOfASubdirectorySite(): iterable
    {
        yield 'a path' => ['/moodle/local/example/index.php/orders', '/moodle/local/example/index.php/orders'];

        yield 'an absolute URL' => ['https://moodle.example/moodle/local/example/index.php/orders', '/moodle/local/example/index.php/orders'];

        yield 'a path outside the site directory' => ['/moodleorders/list', '/moodleorders/list'];
    }

    #[Test]
    public function theRouterOfThePluginAnswersUnderTheSubdirectory(): void
    {
        $previous = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example/moodle'];

        try {
            $router = new MoodleRouter('local_example');
            $router->register('orders', '/orders/{id}', 'Shop\OrderController', 'show');

            self::assertSame('/moodle/local/example/index.php/orders/7?tab=items', (new MoodleUrlResolver($router))->url('orders', ['id' => 7, 'tab' => 'items']));
        } finally {
            $GLOBALS['CFG'] = $previous;
        }
    }

    private function resolvedOn(string $wwwroot, RouterInterface $router): string
    {
        $previous = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => $wwwroot];

        try {
            return (new MoodleUrlResolver($router))->url('orders');
        } finally {
            $GLOBALS['CFG'] = $previous;
        }
    }

    private function router(string $answer = '/local/middag/index.php/admin/connectors/7/edit'): RouterInterface
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('generateUrl')->willReturn($answer);

        return $router;
    }
}
