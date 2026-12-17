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

use Middag\Framework\Http\Routing\RouteEnvironment;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Http\Routing\RouteLoader;
use Middag\Moodle\Runtime\MoodleEnvironmentHint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * `#[Route(env: ...)]` on Moodle.
 *
 * The adapter's loader passes a route env to the framework's loader, so a
 * route declared for one environment loads only there. Without it the
 * framework's loader has a null env and skips every route that declares one,
 * which is what this repository did before (framework #253, `API-STABILITY.md`
 * section "Route env").
 *
 * @internal
 */
#[CoversClass(RouteLoader::class)]
final class RouteLoaderEnvTest extends TestCase
{
    private const string CONTROLLER = 'local_example\RouteLoaderEnvController';

    #[Test]
    public function aRouteDeclaredForDevLoadsOnlyInDev(): void
    {
        $dev = $this->routeNames(RouteEnvironment::DEV);

        self::assertContains('rl_env_dev', $dev);
        self::assertNotContains('rl_env_test', $dev);

        $prod = $this->routeNames(RouteEnvironment::PROD);

        self::assertNotContains('rl_env_dev', $prod);
        self::assertNotContains('rl_env_test', $prod);
    }

    #[Test]
    public function aRouteWithoutEnvLoadsInEveryEnvironment(): void
    {
        foreach ([RouteEnvironment::DEV, RouteEnvironment::TEST, RouteEnvironment::PROD] as $env) {
            self::assertContains('rl_env_any', $this->routeNames($env), $env);
        }
    }

    #[Test]
    public function theDefaultLoaderTakesTheEnvironmentOfTheHost(): void
    {
        // What MoodleEnvironmentHint reports on a site with developer
        // debugging on; the framework's Environment maps it to `development`
        // and RouteEnvironment to `dev`.
        Environment::reportHostHint(MoodleEnvironmentHint::DEV);

        try {
            self::assertSame(
                RouteEnvironment::DEV,
                RouteEnvironment::fromFrameworkEnvironment(Environment::getEnvironment()),
            );

            $names = $this->routeNames(null);

            self::assertContains('rl_env_dev', $names);
            self::assertNotContains('rl_env_test', $names);
            self::assertContains('rl_env_any', $names);
        } finally {
            Environment::reset();
        }
    }

    #[Test]
    public function withoutAHostSignalTheDefaultLoaderIsProduction(): void
    {
        Environment::reset();

        $names = $this->routeNames(null);

        self::assertNotContains('rl_env_dev', $names);
        self::assertNotContains('rl_env_test', $names);
        self::assertContains('rl_env_any', $names);
    }

    #[Test]
    public function theRouterBuildsItsLoaderWithTheHostEnvironment(): void
    {
        Environment::reportHostHint(MoodleEnvironmentHint::DEV);

        try {
            $router = new MoodleRouter('local_example');

            $container = new ContainerBuilder();
            $container->register(self::CONTROLLER, self::CONTROLLER);

            $router->scanAnnotations($container, self::CONTROLLER);

            $routes = $router->getRoutes()->all();

            self::assertArrayHasKey('rl_env_dev', $routes);
            self::assertArrayNotHasKey('rl_env_test', $routes);
        } finally {
            Environment::reset();
        }
    }

    /**
     * @return list<string> the names of the routes the controller loads under the given env
     */
    private function routeNames(?string $env): array
    {
        $container = new ContainerBuilder();
        $container->register(self::CONTROLLER, self::CONTROLLER);

        $routes = new RouteCollection();
        (new RouteLoader('local_example', null, $env))->loadRoutes($routes, $container, self::CONTROLLER);

        return array_keys($routes->all());
    }
}
