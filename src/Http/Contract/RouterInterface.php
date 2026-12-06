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
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adapter-local router contract.
 *
 * The framework ships no router interface: URL generation and route
 * resolution are host concerns, and each adapter keeps its own with the surface
 * the framework's `RouterSignatureConformanceTestCase` fixes. This one extends
 * Symfony's {@see UrlGeneratorInterface}, so a router brings `generate()`,
 * `getContext()` (never null) and `setContext()`, and the kernel, controllers,
 * settings tree and Inertia bootstrap type against it.
 *
 * Public surface: this is the router type consumers type-hint, and
 * {@see Kernel::routing()} returns it. The {@see MoodleRouter} behind it is
 * not public: the kernel constructs it, and nobody outside needs its class name.
 *
 * @api
 */
interface RouterInterface extends UrlGeneratorInterface
{
    /**
     * Retrieve the registered route collection.
     */
    public function getRoutes(): RouteCollection;

    /**
     * Delegate attribute scanning to the route loader.
     *
     * @param ContainerInterface $container     the container whose services the routed controllers are
     * @param null|string        $specificClass the controller class whose routes are read
     */
    public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void;

    /**
     * Generate a URL string for a named route. It never returns an empty
     * string: an unknown route, a missing mandatory parameter and a parameter
     * that fails its requirement throw Symfony's routing exceptions.
     *
     * @param string               $route         route name
     * @param array<string, mixed> $parameters    route parameters; the rest go to the query string
     * @param int                  $referenceType absolute path or absolute URL
     *
     * @throws RouteNotFoundException
     * @throws MissingMandatoryParametersException
     * @throws InvalidParameterException
     */
    public function generateUrl(string $route, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string;

    /**
     * Register a route by hand.
     *
     * @param string                $name         unique route name
     * @param string                $path         URL path (e.g. /users/{id})
     * @param string                $controller   controller class name
     * @param string                $method       method name within the controller
     * @param array<string, string> $requirements regex requirements for parameters
     * @param list<string>          $methods      HTTP methods the route answers; an empty list means any method
     */
    public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void;
}
