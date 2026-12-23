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

use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Ui\Routing\Contract\UrlResolverInterface;
use moodle_url;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The contract's URL seam on a Moodle host.
 *
 * Every caller that turns a route name into a URL — the navigation tree, a
 * page author building an action, a redirect — asks this one object, so a
 * host has one answer per route instead of one per caller.
 *
 * The route is generated through the plugin's router, which puts the entry
 * point of the owning plugin in front of the path, and the result goes
 * through {@see moodle_url} so the answer is local to the site: the URL is
 * root-relative, which is what the contract requires. A client shell reads an
 * absolute `http(s)` href as a link that leaves the app — it opens in a new
 * tab, and the SPA router never gets the click — so an absolute URL would
 * turn every in-app destination into an external one.
 *
 * Root-relative means from the root of the web server: on a site in a
 * subdirectory (`https://host/moodle`) the URL starts with that subdirectory,
 * once. Do not put `wwwroot` in front of it, nor pass it to `moodle_url`,
 * which does.
 *
 * Nothing here special-cases a placeholder. A route whose parameter declares a
 * requirement refuses a literal `{id}`, which is why a row action of a table is
 * resolved per row, with the URL on the row, rather than the wire carrying a
 * URL template.
 *
 * @api
 */
final readonly class MoodleUrlResolver implements UrlResolverInterface
{
    public function __construct(
        private RouterInterface $router,
    ) {}

    /**
     * @param array<string, mixed> $params
     */
    public function url(string $route, array $params = []): string
    {
        $path = $this->router->generateUrl($route, $params, UrlGeneratorInterface::ABSOLUTE_PATH);

        $sitePath = RequestOrigin::sitePath();
        $localPath = RequestOrigin::withoutSitePath($path);

        if ($sitePath !== '' && $localPath === $path && str_starts_with($path, '/')) {
            // Already a path of the web server, outside the site's directory.
            return $path;
        }

        // Moodle answers relative to wwwroot, without the subdirectory.
        return $sitePath . (new moodle_url($localPath))->out_as_local_url(false);
    }
}
