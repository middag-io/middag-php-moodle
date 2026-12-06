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

use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * URL generator that respects per-route plugin base URLs.
 *
 * A route of an external plugin declares `_plugin_base` in its defaults (e.g.
 * `/local/yourplugin/index.php`): this generator puts the site path and that
 * entry point in front of the route, in place of the base URL of the context.
 * A route without `_plugin_base` is generated under the base URL of the
 * context, as Symfony does. The context is never changed.
 *
 * {@see MoodleRouter} builds it itself. Registering this package's `src/` by
 * scanning is not supported, so it is not meant to be autowired.
 *
 * @internal
 */
final class PluginAwareUrlGenerator extends UrlGenerator
{
    public function __construct(
        RouteCollection $routes,
        RequestContext $context,
        /** @var string The path of `$CFG->wwwroot`, in front of a `_plugin_base`. */
        private readonly string $sitePath = '',
    ) {
        parent::__construct($routes, $context);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $route = $this->routes->get($name);

        if (!$route instanceof Route || !$route->hasDefault('_plugin_base')) {
            return parent::generate($name, $parameters, $referenceType);
        }

        $original = $this->context->getBaseUrl();
        $this->context->setBaseUrl($this->sitePath . $route->getDefault('_plugin_base'));

        try {
            return parent::generate($name, $parameters, $referenceType);
        } finally {
            $this->context->setBaseUrl($original);
        }
    }
}
