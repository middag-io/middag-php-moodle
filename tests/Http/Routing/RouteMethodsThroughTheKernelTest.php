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

use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Http\MoodleHttpKernel;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Http\Routing\RouteLoader;
use Middag\Moodle\Security\Authentication;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RequestContext;

/**
 * A `#[Route]` that declares no `methods`, and a route registered by hand
 * through `MoodleRouter::register()` without methods, answer GET (and HEAD,
 * which the matcher allows with GET) and refuse any other method with a 405.
 * A route that declares its methods keeps them.
 *
 * Routes are read by the adapter's RouteLoader or registered on the
 * MoodleRouter, and dispatched by the Moodle kernel, the path a plugin
 * request takes.
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
#[CoversClass(MoodleRouter::class)]
final class RouteMethodsThroughTheKernelTest extends TestCase
{
    #[Test]
    #[DataProvider('readMethods')]
    public function aRouteWithoutMethodsAnswersARead(string $method): void
    {
        self::assertSame(200, $this->dispatch($method, '/implicit')->getStatusCode());
    }

    #[Test]
    #[DataProvider('readMethods')]
    public function aRegisteredRouteWithoutMethodsAnswersARead(string $method): void
    {
        self::assertSame(200, $this->dispatch($method, '/registered-implicit')->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function readMethods(): iterable
    {
        yield 'GET' => ['GET'];

        yield 'HEAD' => ['HEAD'];
    }

    #[Test]
    #[DataProvider('writeMethods')]
    public function aRegisteredRouteWithoutMethodsRefusesAWriteWith405(string $method): void
    {
        $response = $this->dispatch($method, '/registered-implicit');

        self::assertSame(405, $response->getStatusCode());
        self::assertStringNotContainsString('implicit-reached', (string) $response->getContent());
    }

    #[Test]
    public function aRegisteredRouteWithExplicitMethodsKeepsThem(): void
    {
        self::assertSame(200, $this->dispatch('POST', '/registered-post')->getStatusCode());
        self::assertSame(405, $this->dispatch('GET', '/registered-post')->getStatusCode());
    }

    #[Test]
    #[DataProvider('writeMethods')]
    public function aRouteWithoutMethodsRefusesAWriteWith405(string $method): void
    {
        $response = $this->dispatch($method, '/implicit');

        self::assertSame(405, $response->getStatusCode());
        self::assertStringNotContainsString('implicit-reached', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function writeMethods(): iterable
    {
        yield 'POST' => ['POST'];

        yield 'PUT' => ['PUT'];

        yield 'PATCH' => ['PATCH'];

        yield 'DELETE' => ['DELETE'];
    }

    #[Test]
    public function aRouteWithExplicitMethodsKeepsThem(): void
    {
        self::assertSame(200, $this->dispatch('GET', '/explicit')->getStatusCode());
        self::assertSame(200, $this->dispatch('POST', '/explicit')->getStatusCode());
        self::assertSame(405, $this->dispatch('PUT', '/explicit')->getStatusCode());
    }

    #[Test]
    public function aPostOnlyRouteRefusesGet(): void
    {
        self::assertSame(200, $this->dispatch('POST', '/post-only')->getStatusCode());
        self::assertSame(405, $this->dispatch('GET', '/post-only')->getStatusCode());
    }

    private function dispatch(string $method, string $path): Response
    {
        $container = new ContainerBuilder();
        $container->set(AuthenticationInterface::class, new Authentication());

        $router = new MoodleRouter(new RouteLoader());
        $router->scanAnnotations($container, RouteMethodsFixtureController::class);
        $router->register('route_methods_registered_implicit', '/registered-implicit', RouteMethodsFixtureController::class, 'implicit');
        $router->register('route_methods_registered_post', '/registered-post', RouteMethodsFixtureController::class, 'postOnly', methods: ['POST']);

        $routes = $router->getRoutes();
        $container->set(RouteMethodsFixtureController::class, new RouteMethodsFixtureController());

        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            $container,
            $routes,
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
            exceptionRenderer: new MoodleExceptionRenderer(new DefaultExceptionRenderer()),
        );

        $request = $psr17->createServerRequest($method, 'https://moodle.test' . $path, ['REQUEST_METHOD' => $method])
            ->withHeader('Accept', 'application/json');

        return (new HttpFoundationFactory())->createResponse($kernel->handle($request));
    }
}

/**
 * @internal
 */
final class RouteMethodsFixtureController
{
    #[Route(path: '/implicit', name: 'route_methods_implicit')]
    public function implicit(): JsonResponse
    {
        return new JsonResponse(['reached' => 'implicit-reached']);
    }

    #[Route(path: '/explicit', name: 'route_methods_explicit', methods: ['GET', 'POST'])]
    public function explicit(): JsonResponse
    {
        return new JsonResponse(['reached' => 'explicit']);
    }

    #[Route(path: '/post-only', name: 'route_methods_post_only', methods: ['POST'])]
    public function postOnly(): JsonResponse
    {
        return new JsonResponse(['reached' => 'post-only']);
    }
}
