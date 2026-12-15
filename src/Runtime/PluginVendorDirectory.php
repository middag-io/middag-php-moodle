<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

/**
 * The Composer vendor directory that serves a plugin's libraries, for the
 * library version guard.
 *
 * A plugin reaches this library in one of two ways. Installed from a ZIP, it
 * ships its own `vendor/` inside the plugin directory. Installed through
 * Composer at the Moodle root, it has no `vendor/` of its own and its
 * libraries come from the root vendor directory (`$CFG->root/vendor`, or the
 * vendor directory of the project that holds Moodle).
 *
 * {@see of()} answers the plugin's own `vendor/` when it holds a Composer set
 * (`vendor/composer/`), so a ZIP plugin keeps its own set. Otherwise it walks
 * up from the plugin directory through its parents and answers the first
 * directory named `vendor` that holds this library (`vendor/middag-io/moodle`).
 * The walk ends at the first `vendor/` that holds a Composer set
 * (`vendor/composer/`): that is the vendor directory of the project Moodle
 * runs in (`$CFG->root/vendor` on Moodle 5.1 and newer), and a `vendor/`
 * further up belongs to another project. With nothing found, the answer is
 * the plugin's own `vendor/` path, and the guard reports the check as
 * unverifiable, as before.
 *
 * Limits: only a directory named `vendor` is found, so a project that sets
 * another Composer `vendor-dir` gets the unverifiable answer. A `vendor/`
 * without a Composer set is skipped and does not end the walk.
 *
 * It reads no file: it only tests that directories exist.
 *
 * @internal
 */
final class PluginVendorDirectory
{
    /** The directory of this library inside a vendor directory. */
    private const string LIBRARY = '/middag-io/moodle';

    /**
     * The vendor directory that serves the libraries of the plugin at `$pluginDir`.
     *
     * @param null|string $pluginDir the plugin directory, such as `$CFG->dirroot/local/example`
     */
    public static function of(?string $pluginDir): string
    {
        $pluginDir = rtrim((string) $pluginDir, '/\\');
        $own = $pluginDir . '/vendor';

        // A plugin with a Composer set of its own (a ZIP install) keeps it.
        if ($pluginDir === '' || is_dir($own . '/composer')) {
            return $own;
        }

        $dir = $pluginDir;

        while (true) {
            if (is_dir($dir . '/vendor' . self::LIBRARY)) {
                return $dir . '/vendor';
            }

            // The project's own Composer set without this library: a vendor
            // directory further up belongs to another project.
            if (is_dir($dir . '/vendor/composer')) {
                return $own;
            }

            $parent = \dirname($dir);

            if (\in_array($parent, [$dir, '', '.'], true)) {
                return $own;
            }

            $dir = $parent;
        }
    }
}
