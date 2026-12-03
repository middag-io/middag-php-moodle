<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Contract;

use Middag\Moodle\Http\Routing\MoodleRouter;
use Psr\Container\ContainerInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adapter-local router contract.
 *
 * The framework no longer ships a router contract — URL generation and route
 * resolution are host concerns. This contract pins the surface the Moodle
 * adapter's {@see MoodleRouter} exposes and that the kernel,
 * controllers, settings tree and Inertia bootstrap type against.
 *
 * Public surface: this is the router type consumers type-hint —
 * {@see Kernel::routing()} returns it. The {@see MoodleRouter} concrete behind it
 * is not public: the kernel constructs it, nobody outside needs its class name.
 *
 * @api
 */
interface RouterInterface
{
    /**
     * Initialize the routing context (base URL, host, scheme) from globals.
     */
    public function initializeContext(): void;

    /**
     * Retrieve the registered route collection.
     */
    public function getRoutes(): RouteCollection;

    /**
     * Get the current routing context (host, scheme, base path).
     */
    public function getContext(): ?RequestContext;

    /**
     * Register default system routes and global regex requirements.
     */
    public function registerDefaultRoutes(): void;

    /**
     * Delegate annotation/attribute scanning to the route loader.
     *
     * @param ContainerInterface $container     DI container used to autowire controllers
     * @param null|string        $specificClass optional FQCN to scan specifically
     */
    public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void;

    /**
     * Generate a URL string for a named route.
     *
     * @param string               $route         route name
     * @param array<string, mixed> $parameters    route parameters
     * @param int                  $referenceType absolute path or absolute URL
     */
    public function generateUrl(string $route, array $parameters = [], int $referenceType = 1): string;

    /**
     * Register a route by hand.
     *
     * @param string                $name         unique route name
     * @param string                $path         URL path (e.g. /users/{id})
     * @param string                $controller   controller class name
     * @param string                $method       method name within the controller
     *                                            A route registered without methods answers GET only (and HEAD, which
     *                                            the matcher allows with GET); any other method gets 405. Pass the
     *                                            methods of a route that takes a POST or another method.
     * @param array<string, string> $requirements regex requirements for parameters
     * @param list<string>          $methods      HTTP methods the route answers; empty means GET
     */
    public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void;
}
