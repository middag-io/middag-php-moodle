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
use Middag\Moodle\Shared\Util\Debug;
use Middag\Moodle\Support\UrlSupport;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Router.
 *
 * Handles the storage, context resolution, and URL generation for routes.
 * Delegates the discovery (loading) of routes to RouteLoaderInterface.
 *
 * @internal
 *
 * @see RouterInterface
 */
class MoodleRouter implements RouterInterface
{
    /** @var RouteCollection Collection of all registered routes */
    private readonly RouteCollection $routes;

    /** @var null|RequestContext Context containing request info (host, scheme, etc.) */
    private ?RequestContext $context = null;

    /** @var null|UrlGenerator Lazy-loaded URL generator */
    private ?UrlGenerator $generator = null;

    private readonly RouteLoaderInterface $loader;

    /**
     * @param string                    $component the product's component, such as `local_example`
     * @param null|RouteLoaderInterface $loader    optional loader; defaults to the concrete RouteLoader
     */
    public function __construct(
        private readonly string $component,
        ?RouteLoaderInterface $loader = null,
    ) {
        $this->loader = $loader ?? new RouteLoader($component);
        $this->routes = new RouteCollection();
    }

    /**
     * Initializes the routing context from the site: the scheme, host and port
     * of `$CFG->wwwroot` (the origin every request of the adapter has) and the
     * base URL of this Moodle plugin.
     */
    public function initializeContext(): void
    {
        $server = RequestOrigin::serverParameters();
        $secure = ($server['HTTPS'] ?? 'off') === 'on';
        $port = (int) ($server['SERVER_PORT'] ?? ($secure ? 443 : 80));

        // Entry point derived from the running host component (e.g. local_middag
        // → /local/middag/index.php), so the generic adapter never pins a product.
        $this->context = new RequestContext(
            $this->entryPoint(),
            'GET',
            (string) ($server['SERVER_NAME'] ?? 'localhost'),
            $secure ? 'https' : 'http',
            $secure ? 80 : $port,
            $secure ? $port : 443,
        );
    }

    /**
     * Retrieve the registered route collection.
     *
     * @return RouteCollection
     */
    public function getRoutes(): RouteCollection
    {
        return $this->routes;
    }

    /**
     * Get the current routing context (host, scheme, base path).
     */
    public function getContext(): ?RequestContext
    {
        return $this->context;
    }

    /**
     * Registers default system routes (e.g. 404) and global regex patterns.
     */
    public function registerDefaultRoutes(): void
    {
        $this->routes->add('route_not_found', new Route('/404', [
            '_controller' => fn (): Response => new Response('Page not found', 404),
        ]));

        // Global regex requirements for cleaner route definitions in Attributes
        $this->routes->addRequirements([
            'any' => '.*',
            'id' => '[0-9]+',
            'courseid' => '[0-9]+',
            'userid' => '[0-9]+',
            'uuid' => '[0-9a-fA-F\-]{36}',
        ]);
    }

    /**
     * Manually registers a route.
     *
     * @param string       $name         unique route name
     * @param string       $path         URL path (e.g., /users/{id}).
     * @param string       $controller   class name of the controller
     * @param string       $method       method name within the controller
     * @param array        $requirements regex requirements for parameters
     * @param list<string> $methods      HTTP methods the route answers; empty means GET (HEAD rides along)
     */
    public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void
    {
        $this->routes->add($name, new Route(
            $path,
            ['_controller' => [$controller, $method]],
            $requirements,
            methods: $methods !== [] ? $methods : ['GET'],
        ));
    }

    /**
     * Delegates scanning to the Loader.
     *
     * @param ContainerInterface $container
     * @param null|string        $specificClass optional class to scan specifically
     */
    public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void
    {
        $this->loader->loadRoutes($this->routes, $container, $specificClass);
    }

    /**
     * Generates a URL for a given route.
     *
     * @param string $route         route name
     * @param array  $parameters    route parameters
     * @param int    $referenceType absolute path or Absolute URL
     *
     * @return string
     */
    public function generateUrl(
        string $route,
        array $parameters = [],
        int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH
    ): string {
        if (!$this->generator instanceof UrlGenerator) {
            if (!$this->context instanceof RequestContext) {
                $this->initializeContext();
            }

            /** @var RequestContext $context */
            $context = $this->context;
            $this->generator = new PluginAwareUrlGenerator($this->routes, $context, $this->entryPoint());
        }

        try {
            $path = $this->generator->generate($route, $parameters, $referenceType);
        } catch (RouteNotFoundException) {
            // Fallback to avoid crashing the UI if a link is broken
            if (class_exists(Debug::class)) {
                Debug::trace('Route not found: ' . $route);
            }
            // Fallback to 404 route
            $path = $this->generator->generate('route_not_found', [], $referenceType);
        }

        // RouterInterface contracts a string return (platform-agnostic). Normalize
        // the generated path through UrlSupport (double-slash cleanup, absolute
        // base) and emit the URL string. Moodle-specific callers that need a
        // moodle_url (e.g. middag::url_generator) re-wrap this string themselves.
        return UrlSupport::get($path)->out(false);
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
