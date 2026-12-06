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
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Runtime\MoodleHostContext;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RequestContextAwareInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Router.
 *
 * Stores the routes, owns the one routing context of the site and generates
 * URLs. Reading the controllers' `#[Route]` attributes is the
 * {@see RouteLoader}'s, which decorates the framework's.
 *
 * The context is built at construction from `$CFG->wwwroot` (scheme, host and
 * port), never from the `Host` header or `$_SERVER['HTTPS']`, with the
 * product's entry script as its base URL. `getContext()` never returns null.
 * The router is the container's `UrlGeneratorInterface`, so the framework's
 * `redirectToRoute()` and Inertia redirects generate through it.
 *
 * @internal
 *
 * @see RouterInterface
 */
final class MoodleRouter implements RouterInterface, RequestContextAwareInterface
{
    private readonly RouteCollection $routes;

    private RequestContext $context;

    private ?PluginAwareUrlGenerator $generator = null;

    private readonly RouteLoaderInterface $loader;

    /**
     * @param string                    $component the product's component, such as `local_example`
     * @param null|RouteLoaderInterface $loader    optional loader; defaults to the decorated {@see RouteLoader}
     */
    public function __construct(
        private readonly string $component,
        ?RouteLoaderInterface $loader = null,
    ) {
        $this->loader = $loader ?? new RouteLoader($component);
        $this->routes = new RouteCollection();

        // Entry point derived from the running host component (e.g. local_middag
        // -> /local/middag/index.php), so the generic adapter never pins a product.
        $this->context = RequestOrigin::requestContext(RequestOrigin::sitePath() . $this->entryPoint());
    }

    public function getRoutes(): RouteCollection
    {
        return $this->routes;
    }

    public function getContext(): RequestContext
    {
        return $this->context;
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
        $this->generator = null;
    }

    public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void
    {
        // An empty list stays empty: the route answers any method.
        $this->routes->add($name, new Route(
            $path,
            ['_controller' => [$controller, $method]],
            $requirements,
            methods: $methods,
        ));
    }

    public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void
    {
        $this->loader->loadRoutes($this->routes, $container, $specificClass);
    }

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $this->generator ??= new PluginAwareUrlGenerator($this->routes, $this->context, RequestOrigin::sitePath());

        return $this->generator->generate($name, $parameters, $referenceType);
    }

    public function generateUrl(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        return $this->generate($route, $parameters, $referenceType);
    }

    /**
     * The plugin's web entry-point script, derived from the running host
     * component (e.g. /local/middag/index.php).
     */
    private function entryPoint(): string
    {
        return '/' . MoodleHostContext::slashed($this->component) . '/index.php';
    }
}
