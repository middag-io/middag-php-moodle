<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Inertia;

use core\component as core_component;
use core\context\system;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Support\OutputSupport;
use Middag\Moodle\Support\PageSupport;
use moodle_page;
use moodle_url;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The Moodle host's Inertia configuration.
 *
 * {@see configuration()} builds the plugin's {@see InertiaConfiguration}: the
 * compiled bundle path that decides the asset version, the URL generator over
 * the plugin's router, and the first-visit HTML bootstrap inside Moodle's
 * page layout. `MoodleBootstrap` binds it as a service and the framework's
 * `InertiaRequestListener`, its only reader, writes it on the main request.
 * The shared props are not part of the configuration: the host props are the
 * provider service {@see InertiaSharedProps}.
 *
 * Two methods are part of the supported surface (each method carries the
 * tag), and a plugin calls them:
 *
 * - {@see configuration()}, from the plugin's composition root, to start from
 *   the adapter's configuration and change a field, such as its own mount id:
 *   `new InertiaConfiguration(..., htmlBootstrap: $base->htmlBootstrap, appId: 'example-app')`;
 * - {@see htmlBootstrap()}, from the plugin's own `htmlBootstrap` closure, to
 *   render the first visit of a page with another AMD entry point of the
 *   plugin, such as a second SPA bundle.
 *
 * The class itself and its other methods are internal: do not instantiate
 * it, extend it or call {@see mountMarkup()}.
 *
 * @internal
 */
final class MoodleInertiaBootstrap
{
    /**
     * The Inertia configuration of the plugin `$component`.
     *
     * The convention is one Inertia bundle per component: each plugin ships
     * `{component}/inertia_app` as its entry point, a thin AMD wrapper exposing
     * `init()` (Moodle's `js_call_amd` contract) that boots the compiled SPA
     * bundle, built to `amd/build/inertia_app.min.js` of the component.
     *
     * The answer sets `bundlePath`, `urlGenerator` and `htmlBootstrap`, and
     * leaves `version` null and `appId` at the framework's default (`app`).
     * A composition root that needs another value builds a new
     * {@see InertiaConfiguration} from these fields.
     *
     * @param RouterInterface $router    the plugin's router; route names become absolute paths
     * @param string          $component the plugin component, such as `local_example`
     *
     * @api
     */
    public static function configuration(RouterInterface $router, string $component): InertiaConfiguration
    {
        global $CFG;
        $amdModule = $component . '/inertia_app';

        return new InertiaConfiguration(
            bundlePath: $CFG->dirroot . self::componentWebBase($component) . '/amd/build/inertia_app.min.js',
            urlGenerator: static fn (string $route, array $params): string => $router->generateUrl($route, $params, UrlGeneratorInterface::ABSOLUTE_PATH),
            htmlBootstrap: static fn (array $page, string $json, string $attr): Response => self::htmlBootstrap($amdModule, $page, $json, $attr),
        );
    }

    /**
     * Render the first-visit page: the Inertia mount point inside Moodle's
     * page layout (header and footer).
     *
     * Calls `init()` of `$amdModule` through `$PAGE->requires->js_call_amd()`,
     * adds `styles/middag-app.css` and `styles/isolation.css` of the module's
     * component when they exist, gives the page the system context and the
     * request URL when the request set neither, and writes the appearance
     * script before the mount point to avoid a flash of the wrong theme. The
     * mount point and the page data element carry the app id of
     * `InertiaFactory::getAppId()`, which the framework sets from
     * `InertiaConfiguration::$appId`.
     *
     * The first three parameters are the ones the framework passes to an
     * `htmlBootstrap` closure, so a plugin's closure forwards them as given:
     * `static fn (array $page, string $json, string $attr): Response =>
     * MoodleInertiaBootstrap::htmlBootstrap('local_example/inertia_app', $page, $json, $attr)`.
     *
     * @param string               $amdModule the AMD entry point, `{component}/{module}`, such as `local_example/inertia_app`
     * @param array<string, mixed> $page      the Inertia page payload (component, props, url, version)
     * @param string               $json      the page payload encoded with `JSON_HEX_TAG`, `JSON_HEX_APOS`, `JSON_HEX_QUOT` and `JSON_HEX_AMP`, written as is inside the page data element
     * @param string               $attr      the same JSON escaped for an HTML attribute; not used by this page, kept for the framework's closure signature
     *
     * @api
     */
    public static function htmlBootstrap(string $amdModule, array $page, string $json, string $attr): Response
    {
        global $CFG, $PAGE;
        self::setUpPage($PAGE);
        $component = strstr($amdModule, '/', true) ?: $amdModule;
        $webBase = self::componentWebBase($component);
        $PAGE->requires->js_call_amd($amdModule, 'init');

        // These two paths are a CONVENTION, not a guarantee: nothing requires a
        // consumer to build its CSS into `styles/`, and a consumer that emits it
        // elsewhere — as a bundled asset, say — would get a `<link>` to a file it
        // never ships, i.e. a 404 per page with no way to opt out.
        //
        // A file check rather than a config flag: the convention keeps working
        // untouched for whoever does ship the files, and no consumer has to declare
        // anything. Costs one is_readable() per sheet per page.
        //
        // Note the base is the component that owns the CONTEXT, not the plugin
        // serving the request (see componentWebBase) — a consumer routing pages
        // through another component's context resolves these against that one.
        foreach (['/styles/middag-app.css', '/styles/isolation.css'] as $sheet) {
            if (is_readable($CFG->dirroot . $webBase . $sheet)) {
                $PAGE->requires->css($webBase . $sheet);
            }
        }

        // Blocking appearance script — toggles .dark on <html> before React mount
        // to prevent flash of wrong theme (~200 bytes, runs synchronously).
        $appearance = <<<'JS'
        <script>(function(){var s=localStorage.getItem('middag-appearance')||'system';var t=s==='system'?matchMedia('(prefers-color-scheme:dark)').matches?'dark':'light':s;document.documentElement.classList.toggle('dark',t==='dark')})()</script>
        JS;

        // Inertia v3 server-side bootstrap: the client reads the initial page
        // from a <script type="application/json" data-page="{id}"> element whose
        // data-page matches the createInertiaApp id, not from a div[data-page]
        // attribute. The mount div carries the same
        // id so createInertiaApp's getElementById(id) finds it. The id comes from
        // InertiaFactory (the plugin composition root sets it via setAppId),
        // keeping this generic Moodle adapter plugin-agnostic.
        // $json is JSON_HEX_TAG/APOS/QUOT/AMP-encoded, so '<', '>', '&', quotes are
        // \u-escaped — no </script> breakout is possible inside the JSON block.
        // Moodle's header comes after the requires above, so they reach the page.
        $html = OutputSupport::header(true)
            . self::mountMarkup(InertiaFactory::getAppId(), $appearance, $json, $component)
            . OutputSupport::footer(true);

        return new Response($html);
    }

    /**
     * Assemble the mount markup around the app id.
     *
     * The id is escaped for both attributes it lands in; `$json` is already
     * encoded by the caller (JSON_HEX_*) and `$appearance` is a constant script.
     *
     * The mount element carries `data-middag-scope` with the Frankenstyle name
     * of the plugin that owns the context, the contract the React side reads to
     * scope styles and storage to one plugin (middag-io/middag-react#252). The
     * component is escaped like the id.
     *
     * @param string $appId      the Inertia app id, from `InertiaFactory::getAppId()`
     * @param string $appearance the blocking appearance script written before the mount point
     * @param string $json       the page payload, already JSON_HEX_* encoded
     * @param string $component  the Frankenstyle component owning the context, such as `local_example`
     *
     * @internal
     */
    public static function mountMarkup(string $appId, string $appearance, string $json, string $component): string
    {
        $id = htmlspecialchars($appId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $scope = htmlspecialchars($component, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
            {$appearance}
            <div id="{$id}" class="middag-root" data-middag-scope="{$scope}"></div>
            <script type="application/json" data-page="{$id}">{$json}</script>
        HTML;
    }

    /**
     * Give the page a context and a URL when the request did not: a route
     * open to everyone calls no `require_login()`, which would have set the
     * context, and Moodle then warns on the layout that the context and the
     * URL were not set. The system context, as Moodle falls back to, and the
     * URL of the request.
     */
    private static function setUpPage(mixed $page): void
    {
        if (!$page instanceof moodle_page) {
            return;
        }

        // Moodle keeps no getter that does not warn: read the property it falls back on.
        $context = (new ReflectionProperty(moodle_page::class, '_context'))->getValue($page);

        if ($context === null) {
            PageSupport::setContext(system::instance());
        }

        if (!$page->has_set_url()) {
            $page->set_url(new moodle_url(qualified_me()));
        }
    }

    /**
     * Web path (relative to wwwroot) where this component's plugin files are
     * served, e.g. local_middag → /local/middag. Derived from the Moodle
     * component directory so it is correct for any plugin type (local, mod,
     * block, …) and never doubles the type prefix the way `'/local/' . component`
     * would for a frankenstyle name like `local_middag`.
     *
     * @param string $component the plugin component, such as `local_example`
     */
    private static function componentWebBase(string $component): string
    {
        global $CFG;
        $dir = core_component::get_component_directory($component);

        return substr((string) $dir, strlen($CFG->dirroot));
    }
}
