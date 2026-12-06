<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use LogicException;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Moodle\Http\Routing\RouteLoader;
use Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes\DiscoveredController;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\UndiscoveredController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * Discovery registers the controllers of a plugin's `classes/` directory as
 * services tagged by autoconfiguration; a route to a controller outside it
 * fails with the framework's error.
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
final class DiscoveredControllersAreServicesTest extends TestCase
{
    #[Test]
    public function aDiscoveredControllerIsATaggedPublicService(): void
    {
        $builder = $this->compiled();

        self::assertTrue($builder->hasDefinition(DiscoveredController::class));
        $definition = $builder->getDefinition(DiscoveredController::class);
        self::assertTrue($definition->hasTag('controller.service_arguments'));
        self::assertTrue($definition->isPublic(), 'The argument locator pass makes a controller public, as Symfony does.');

        $routes = new RouteCollection();
        (new RouteLoader('local_producta'))->loadRoutes($routes, $builder, DiscoveredController::class);
        self::assertNotNull($routes->get('discovered'));
    }

    #[Test]
    public function aRouteToAnUndiscoveredControllerFailsWithTheFrameworksError(): void
    {
        $builder = $this->compiled();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is not registered as a service');

        (new RouteLoader('local_producta'))->loadRoutes(new RouteCollection(), $builder, UndiscoveredController::class);
    }

    private function compiled(): ContainerBuilder
    {
        return FixtureComposition::compile('local_producta', static function (ContainerBuilder $builder): void {
            ServiceDiscovery::register($builder, __DIR__ . '/../Fixture/Discovery', 'Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes', sourceDirectory: 'classes');
        });
    }
}
