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

use Middag\Framework\Http\Routing\AttributeRouteControllerLoader;
use Middag\Moodle\Http\Routing\RouteLoader;
use Middag\Moodle\Tests\Http\Routing\Fixture\ParityController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * The adapter's loader reads `#[Route]` as Symfony's attribute loader does:
 * the same routes, in the same order, with the same path, methods,
 * requirements, defaults, host, schemes and priority. A controller
 * of the product itself gets nothing added, and one of another plugin gets
 * the `_plugin_base` default and nothing else.
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
final class RouteLoaderParityTest extends TestCase
{
    #[Test]
    public function theRoutesAreSymfonysOwn(): void
    {
        $expected = (new AttributeRouteControllerLoader())->load(ParityController::class);
        $actual = $this->load('local_example', ParityController::class);

        self::assertSame(array_keys($expected->all()), array_keys($actual->all()), 'names and order');
        self::assertEquals($expected->all(), $actual->all());
    }

    #[Test]
    public function noMethodsMeansAnyMethodAsInSymfony(): void
    {
        $routes = $this->load('local_example', ParityController::class);

        self::assertSame([], $routes->get('parity_plain')?->getMethods());
        self::assertSame(['POST'], $routes->get('parity_post')?->getMethods());
    }

    #[Test]
    public function priorityAndLocalizedPathsSurvive(): void
    {
        $routes = $this->load('local_example', ParityController::class);
        $names = array_keys($routes->all());

        self::assertLessThan(array_search('parity_low', $names, true), array_search('parity_high', $names, true));
        self::assertNotNull($routes->get('parity_localized.en'));
        self::assertNotNull($routes->get('parity_localized.pt'));
    }

    #[Test]
    public function aControllerOfAnotherPluginDiffersByThePluginBaseOnly(): void
    {
        $class = 'local_yourplugin\RouteLoaderWebController';
        $expected = (new AttributeRouteControllerLoader())->load($class);

        foreach ($expected->all() as $route) {
            $route->setDefault('_plugin_base', '/local/yourplugin/index.php');
        }

        self::assertEquals($expected->all(), $this->load('local_example', $class)->all());
    }

    #[Test]
    public function theProductsOwnControllerGetsNoPluginBase(): void
    {
        foreach ($this->load('local_example', 'local_example\RouteLoaderHomeController')->all() as $route) {
            self::assertFalse($route->hasDefault('_plugin_base'));
        }
    }

    private function load(string $component, string $class): RouteCollection
    {
        $container = new ContainerBuilder();
        $container->register($class, $class);

        $routes = new RouteCollection();
        (new RouteLoader($component))->loadRoutes($routes, $container, $class);

        return $routes;
    }
}
