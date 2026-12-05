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
 * Moodle's own environment signals, unmapped.
 *
 * It reads only Moodle's test and debug signals, never a plugin
 * configuration key: a Behat site run gives `behat`, developer debugging
 * gives `debugdeveloper`, and no signal gives null. The framework maps the
 * raw hint to `dev`, `test` or `prod`; the adapter never does.
 *
 * @api
 */
final class MoodleEnvironmentHint
{
    public const string BEHAT = 'behat';

    public const string DEBUG_DEVELOPER = 'debugdeveloper';

    private function __construct() {}

    /** The raw hint of the running Moodle, or null without a signal. */
    public static function hint(): ?string
    {
        global $CFG;

        if (\defined('BEHAT_SITE_RUNNING') && \constant('BEHAT_SITE_RUNNING') === true) {
            return self::BEHAT;
        }

        if (isset($CFG->debugdeveloper) && (bool) $CFG->debugdeveloper) {
            return self::DEBUG_DEVELOPER;
        }

        return null;
    }
}
