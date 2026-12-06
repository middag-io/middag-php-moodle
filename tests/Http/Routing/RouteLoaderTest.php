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

use LogicException;
use Middag\Framework\Http\Contract\RouteLoaderInterface;
use Middag\Moodle\Http\Routing\RouteLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * The adapter's loader decorates the framework's: the framework reads the
 * attributes and refuses a controller that is not a service, and the adapter
 * adds the entry point of a controller that belongs to another plugin.
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
final class RouteLoaderTest extends TestCase
{
    private const string HOME = 'local_example\RouteLoaderHomeController';

    private const string WEB = 'local_yourplugin\RouteLoaderWebController';

    private const string API = 'local_yourplugin\RouteLoaderApiController';

    private const string EXTERNAL = 'App\Controller\RouteLoaderExternalController';

    #[Test]
    public function itIsTheRouteLoaderContract(): void
    {
        self::assertInstanceOf(RouteLoaderInterface::class, new RouteLoader('local_example'));
    }

    #[Test]
    public function noClassReadsNothing(): void
    {
        $routes = new RouteCollection();

        (new RouteLoader('local_example'))->loadRoutes($routes, new ContainerBuilder(), null);

        self::assertCount(0, $routes);
    }

    #[Test]
    public function theProductsOwnControllerKeepsTheEntryPointOfTheContext(): void
    {
        $route = $this->load(self::HOME)->get('rl_home');

        self::assertNotNull($route);
        self::assertFalse($route->hasDefault('_plugin_base'));
        self::assertSame([self::HOME, 'index'], $route->getDefault('_controller'));
    }

    #[Test]
    public function aPageControllerOfAnotherPluginGetsItsIndexEntryPoint(): void
    {
        $route = $this->load(self::WEB)->get('lyp_dashboard');

        self::assertSame('/local/yourplugin/index.php', $route?->getDefault('_plugin_base'));
    }

    #[Test]
    public function anApiControllerOfAnotherPluginGetsItsAjaxEntryPoint(): void
    {
        $route = $this->load(self::API)->get('lyp_ping');

        self::assertSame('/local/yourplugin/ajax.php', $route?->getDefault('_plugin_base'));
        self::assertSame(['GET', 'POST'], $route->getMethods());
    }

    #[Test]
    public function aClassOutsideTheLocalNamespaceGetsNoEntryPoint(): void
    {
        $route = $this->load(self::EXTERNAL)->get('app_external');

        self::assertNotNull($route);
        self::assertFalse($route->hasDefault('_plugin_base'));
    }

    #[Test]
    public function aControllerThatIsNotAServiceFailsWithTheFrameworksError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is not registered as a service');

        (new RouteLoader('local_example'))->loadRoutes(new RouteCollection(), new ContainerBuilder(), self::HOME);
    }

    #[Test]
    public function theLoaderRegistersNoDefinition(): void
    {
        $container = new ContainerBuilder();
        $container->register(self::WEB, self::WEB);

        $before = array_keys($container->getDefinitions());

        (new RouteLoader('local_example'))->loadRoutes(new RouteCollection(), $container, self::WEB);

        self::assertSame($before, array_keys($container->getDefinitions()));
    }

    private function load(string $class): RouteCollection
    {
        $container = new ContainerBuilder();
        $container->register($class, $class);

        $routes = new RouteCollection();
        (new RouteLoader('local_example'))->loadRoutes($routes, $container, $class);

        return $routes;
    }
}
