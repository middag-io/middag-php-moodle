<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Routing;

use Middag\Framework\Http\Contract\RouteLoaderInterface;
use Middag\Framework\Http\Routing\RouteEnvironment;
use Middag\Framework\Http\Routing\RouteLoader as FrameworkRouteLoader;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Route loader of the adapter.
 *
 * It decorates the framework's loader, which reads `#[Route]` through
 * Symfony's own attribute loader and refuses a controller that is not a
 * service. The decoration adds one thing: a route of a controller that
 * belongs to another plugin gets the `_plugin_base` default, so
 * {@see PluginAwareUrlGenerator} generates its URLs under that plugin's entry
 * point. A route that declares no `methods` answers any method, as in Symfony.
 *
 * The framework's loader receives the route env of the running Moodle, so
 * `#[Route(env: ...)]` behaves here as it does on the standalone: the host
 * environment comes from the framework's `Environment` (fed by
 * {@see MoodleEnvironmentHint}) and is mapped with
 * {@see RouteEnvironment::fromFrameworkEnvironment()}. A route that declares
 * no `env` loads in every environment.
 *
 * @internal
 *
 * @see RouteLoaderInterface
 */
final readonly class RouteLoader implements RouteLoaderInterface
{
    private RouteLoaderInterface $inner;

    /**
     * @param string                    $component the plugin's component, such as `local_example`
     * @param null|RouteLoaderInterface $inner     the loader decorated; defaults to the framework's
     * @param null|string               $env       the route env (`dev`, `test` or `prod`) the default
     *                                             inner loader matches `#[Route(env: ...)]` against;
     *                                             null resolves it from the host environment. Ignored
     *                                             when `$inner` is given, which carries its own.
     */
    public function __construct(
        private string $component,
        ?RouteLoaderInterface $inner = null,
        ?string $env = null,
    ) {
        $this->inner = $inner ?? new FrameworkRouteLoader($env ?? self::hostRouteEnv());
    }

    /**
     * @param RouteCollection    $collection route collection to populate
     * @param ContainerInterface $container  the container whose services the routed controllers are
     * @param null|string        $className  FQCN to read; null reads nothing
     */
    public function loadRoutes(RouteCollection $collection, ContainerInterface $container, ?string $className): void
    {
        if ($className === null) {
            return;
        }

        $loaded = new RouteCollection();
        $this->inner->loadRoutes($loaded, $container, $className);

        $pluginBase = $this->resolvePluginBase($className);

        if ($pluginBase !== null) {
            foreach ($loaded->all() as $route) {
                $route->setDefault('_plugin_base', $pluginBase);
            }
        }

        // Keeps the priority each route was loaded with.
        $collection->addCollection($loaded);
    }

    /** The route env of the running host, from the framework's environment. */
    private static function hostRouteEnv(): string
    {
        return RouteEnvironment::fromFrameworkEnvironment(Environment::getEnvironment());
    }

    /**
     * Resolve the plugin base URL from a controller's FQCN.
     *
     * Returns null for the plugin's own classes (they use the entry point of
     * the routing context). For a class of another plugin, returns:
     *   - `/local/{plugin}/ajax.php`  for API controller subclasses (JSON endpoints)
     *   - `/local/{plugin}/index.php` for all other controllers (web/Inertia)
     */
    private function resolvePluginBase(string $class): ?string
    {
        if (str_starts_with($class, $this->component . '\\')) {
            return null;
        }

        // local_yourplugin\... gives 'local_yourplugin'. Only the first
        // underscore is replaced, so a name such as local_my_plugin becomes
        // local/my_plugin.
        $parts = explode('\\', $class);

        if (\count($parts) >= 2 && str_starts_with($parts[0], 'local_')) {
            $pluginDirectory = preg_replace('/^local_/', 'local/', $parts[0]);

            $entryFile = is_subclass_of($class, AbstractApiController::class)
                ? 'ajax.php'
                : 'index.php';

            return '/' . $pluginDirectory . '/' . $entryFile;
        }

        return null;
    }
}
