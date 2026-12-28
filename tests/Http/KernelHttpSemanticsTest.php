<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Http\Routing\Fixture\RoutedKernelTestCase;
use Middag\Moodle\Tests\Http\Routing\Fixture\SemanticsController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The routes of the Moodle router are matched and answered as Symfony's
 * `HttpKernel` does: a path that no route has is a 404, a path whose route
 * takes other methods is a 405 with `Allow`, HEAD rides along with GET, a
 * requirement that fails is a 404, and a route registered by hand with no
 * methods answers any method.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
#[CoversClass(RequestOrigin::class)]
final class KernelHttpSemanticsTest extends RoutedKernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->install(
            [SemanticsController::class],
            static function (RouterInterface $router): void {
                $router->register('sem_registered', '/sem/registered', SemanticsController::class, 'registered');
                $router->register('sem_registered_post', '/sem/registered-post', SemanticsController::class, 'registered', methods: ['POST']);
            },
        );
    }

    #[Test]
    public function aPathWithoutRouteIs404(): void
    {
        self::assertSame(404, $this->serve('/sem/nowhere')->getStatusCode());
    }

    #[Test]
    public function aRouteThatTakesOtherMethodsIs405WithAllow(): void
    {
        $response = $this->serve('/sem/only-post');

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->headers->get('Allow'));
        self::assertSame(200, $this->serve('/sem/only-post', 'POST')->getStatusCode());
    }

    #[Test]
    public function theSamePathAnswersEachMethodItsOwnRoute(): void
    {
        self::assertSame('list', self::json($this->serve('/sem/items'))['action']);
        self::assertSame('create', self::json($this->serve('/sem/items', 'POST'))['action']);

        $response = $this->serve('/sem/items', 'DELETE');
        self::assertSame(405, $response->getStatusCode());
        self::assertEqualsCanonicalizing(['GET', 'POST'], array_map('trim', explode(',', (string) $response->headers->get('Allow'))));
    }

    #[Test]
    #[DataProvider('readMethods')]
    public function aRouteWithoutDeclaredMethodsAnswersAReadAsSymfonyDoes(string $method): void
    {
        self::assertSame(200, $this->serve('/sem/item/12', $method)->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function readMethods(): iterable
    {
        yield 'GET' => ['GET'];

        yield 'HEAD' => ['HEAD'];

        yield 'POST' => ['POST'];

        yield 'DELETE' => ['DELETE'];
    }

    #[Test]
    public function headRidesAlongWithAGetRoute(): void
    {
        self::assertSame(200, $this->serve('/sem/items', 'HEAD')->getStatusCode());
        self::assertSame(405, $this->serve('/sem/only-post', 'HEAD')->getStatusCode());
    }

    #[Test]
    public function requirementsAndDefaultsApply(): void
    {
        $body = self::json($this->serve('/sem/item/42'));

        self::assertSame(['action' => 'item', 'id' => '42', 'tab' => 'info', 'method' => 'GET'], $body);
        self::assertSame('billing', self::json($this->serve('/sem/item/42/billing'))['tab']);
        self::assertSame(404, $this->serve('/sem/item/abc')->getStatusCode());
    }

    #[Test]
    #[DataProvider('anyMethods')]
    public function aRouteRegisteredByHandWithoutMethodsAnswersAnyMethod(string $method): void
    {
        $body = self::json($this->serve('/sem/registered', $method));

        self::assertSame('registered', $body['action']);
        self::assertSame($method, $body['method']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function anyMethods(): iterable
    {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            yield $method => [$method];
        }
    }

    #[Test]
    public function aRouteRegisteredByHandWithMethodsKeepsThem(): void
    {
        self::assertSame(200, $this->serve('/sem/registered-post', 'POST')->getStatusCode());

        $response = $this->serve('/sem/registered-post');
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->headers->get('Allow'));
    }
}
