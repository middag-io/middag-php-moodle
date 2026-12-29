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

use Middag\Framework\Kernel\Bootstrap\NullMaintenanceGate;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;

use function function_exists;

/**
 * Moodle maintenance gate.
 *
 * Reports whether Moodle is mid-upgrade / mid-install so the kernel stands down
 * instead of booting modules/routes against a half-upgraded core.
 *
 * Probes, in order:
 *   - `during_initial_install()` (true while the site has no config table yet —
 *     the very first install run);
 *   - `$CFG->upgraderunning` (the time until which Moodle holds an update of the
 *     core or of a plugin), or `CLI_UPGRADE_RUNNING` in the process of an update
 *     with no maintenance, while a version is still to be written.
 *
 * Replaces the framework's default {@see NullMaintenanceGate}
 * (which always reports "not under maintenance") for the Moodle host.
 *
 * @internal
 */
final class MoodleMaintenanceGate implements MaintenanceGateInterface
{
    public function isUnderMaintenance(): bool
    {
        global $CFG;

        if (function_exists('during_initial_install') && during_initial_install()) {
            return true;
        }

        // Until when Moodle holds the update: one that died does not stop the
        // plugin for ever. An update with no maintenance says it to its own process.
        $isUpdating = (int) ($CFG->upgraderunning ?? 0) > time() || (defined('CLI_UPGRADE_RUNNING') && constant('CLI_UPGRADE_RUNNING'));

        // At its end, with every version written, Moodle reads the settings of the plugins.
        return $isUpdating && (!function_exists('moodle_needs_upgrading') || moodle_needs_upgrading(false));
    }
}
