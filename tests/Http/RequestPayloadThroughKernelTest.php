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

use FilesystemIterator;
use local_plugina\route\ProxyRoute;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Http\Routing\Fixture\PayloadController;
use Middag\Moodle\Tests\Http\Routing\Fixture\PayloadInput;
use Middag\Moodle\Tests\Http\Routing\Fixture\RoutedKernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * `#[MapRequestPayload]` and `#[MapQueryString]` map the request into a DTO
 * through the plugin entry and through the native router bridge. The adapter
 * adds no value resolver: the framework's kernel does the mapping.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[CoversClass(RouterBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class RequestPayloadThroughKernelTest extends RoutedKernelTestCase
{
    #[Test]
    public function theBodyOfAPostBecomesTheDtoThroughThePluginEntry(): void
    {
        $this->routed();

        $body = self::json($this->serve('/payload/store', 'POST', post: ['name' => 'Course A', 'quantity' => '3']));

        self::assertSame(['name' => 'Course A', 'quantity' => 3, 'type' => PayloadInput::class], $body);
    }

    #[Test]
    public function theQueryStringBecomesTheDtoThroughThePluginEntry(): void
    {
        $this->routed();

        $body = self::json($this->serve('/payload/search', query: ['term' => 'algebra', 'page' => '2']));

        self::assertSame(['term' => 'algebra', 'page' => 2], $body);
    }

    #[Test]
    public function aBodyThatDoesNotFitTheDtoIsA422ForAJsonClient(): void
    {
        $this->routed();

        $response = $this->serve('/payload/store', 'POST', ['Accept' => 'application/json'], ['quantity' => 'many']);

        self::assertSame(422, $response->getStatusCode());
    }

    #[Test]
    public function theBodyAndTheQueryStringBecomeTheDtoThroughTheNativeRouterBridge(): void
    {
        $this->routed();

        require_once __DIR__ . '/../Runtime/Fixture/NativeRoutes.php';
        $this->script->plugin('plugina');
        $this->script->run($this->script->router());
        $GLOBALS['__middag_test_dispatched_route'] = [ProxyRoute::class, 'proxy'];

        $psr17 = new Psr17Factory();
        $post = $psr17->createServerRequest('POST', 'https://moodle.example/r.php/local_plugina/payload/store', [
            'SCRIPT_NAME' => '/r.php',
            'SCRIPT_FILENAME' => '/var/www/html/r.php',
            'PHP_SELF' => '/r.php/local_plugina/payload/store',
            'REQUEST_URI' => '/r.php/local_plugina/payload/store',
        ])->withHeader('Content-Type', 'application/x-www-form-urlencoded')->withParsedBody(['name' => 'Bridged', 'quantity' => '7']);

        $response = RouterBridgeSupport::proxyRequest(PluginAKernel::class, $post, $psr17->createResponse(), 'payload/store');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(['name' => 'Bridged', 'quantity' => 7], array_intersect_key(json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR), ['name' => 1, 'quantity' => 1]));

        $get = $psr17->createServerRequest('GET', 'https://moodle.example/r.php/local_plugina/payload/search?term=bridge&page=4', [
            'SCRIPT_NAME' => '/r.php',
            'SCRIPT_FILENAME' => '/var/www/html/r.php',
            'PHP_SELF' => '/r.php/local_plugina/payload/search',
            'REQUEST_URI' => '/r.php/local_plugina/payload/search?term=bridge&page=4',
        ])->withQueryParams(['term' => 'bridge', 'page' => '4']);

        $response = RouterBridgeSupport::proxyRequest(PluginAKernel::class, $get, $psr17->createResponse(), 'payload/search');

        self::assertSame(['term' => 'bridge', 'page' => 4], json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function theOnlyValueResolverOfTheAdapterGoesAroundTheOneOfTheFramework(): void
    {
        $resolvers = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/src', FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'ValueResolverInterface')) {
                $resolvers[] = $file->getFilename();
            }
        }

        // It changes what a file field of Moodle sent, and the framework does the rest.
        self::assertSame(['DraftFileFormResolver.php'], $resolvers);
    }

    private function routed(): void
    {
        $this->install(
            [],
            null,
            static function (ContainerBuilder $builder): void {
                $builder->register(PayloadController::class, PayloadController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
            },
        );
        $inner = FixtureComposition::$builders[PluginAKernel::class];
        FixtureComposition::$builders[PluginAKernel::class] = static function (RouterInterface $router) use ($inner): ContainerBuilder {
            $builder = $inner($router);
            $router->register('payload_store', '/payload/store', PayloadController::class, 'store', methods: ['POST']);
            $router->register('payload_search', '/payload/search', PayloadController::class, 'search', methods: ['GET']);
            // The native router bridge reaches the plugin under /api.
            $router->register('payload_store_bridge', '/api/payload/store', PayloadController::class, 'store', methods: ['POST']);
            $router->register('payload_search_bridge', '/api/payload/search', PayloadController::class, 'search', methods: ['GET']);

            $builder->set(RouteCollection::class, $router->getRoutes());

            return $builder;
        };
    }
}
