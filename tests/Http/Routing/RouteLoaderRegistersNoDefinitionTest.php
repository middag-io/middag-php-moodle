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
use Middag\Moodle\Http\Routing\RouteLoader;
use Middag\Moodle\Tests\Runtime\Fixture\UndiscoveredController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * The route loader reads routes and registers no definition: a controller
 * that is not a service is an error, never a definition added on the fly.
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
final class RouteLoaderRegistersNoDefinitionTest extends TestCase
{
    #[Test]
    public function aRegisteredControllerLoadsItsRoutesAndAddsNoDefinition(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(UndiscoveredController::class, UndiscoveredController::class);

        $before = array_keys($builder->getDefinitions());

        $routes = new RouteCollection();
        (new RouteLoader('local_example'))->loadRoutes($routes, $builder, UndiscoveredController::class);

        self::assertNotNull($routes->get('undiscovered'));
        self::assertSame($before, array_keys($builder->getDefinitions()));
    }

    #[Test]
    public function anUnregisteredControllerIsAnErrorAndNoDefinition(): void
    {
        $builder = new ContainerBuilder();
        $before = array_keys($builder->getDefinitions());

        try {
            (new RouteLoader('local_example'))->loadRoutes(new RouteCollection(), $builder, UndiscoveredController::class);
            self::fail('The loader must refuse a controller that is not a service.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('never registers a controller', $logicException->getMessage());
        }

        self::assertSame($before, array_keys($builder->getDefinitions()));
        self::assertFalse($builder->hasDefinition(UndiscoveredController::class));
    }
}
