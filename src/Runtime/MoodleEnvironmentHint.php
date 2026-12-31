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

use Middag\Framework\Shared\Util\Environment;

/**
 * Moodle's own environment signals, reported raw to the framework.
 *
 * It reads only Moodle's test and debug signals, never a plugin
 * configuration key: a Behat site run gives `test`, developer debugging
 * gives `dev`, and no signal gives null. The framework's `Environment`
 * maps the hint after `PHPUNIT_TEST`, `MIDDAG_ENV` and `APP_ENV`; the
 * adapter never maps.
 *
 * @internal
 */
final class MoodleEnvironmentHint
{
    public const string TEST = 'test';

    public const string DEV = 'dev';

    private function __construct() {}

    /** The raw hint of the running Moodle, or null without a signal. */
    public static function hint(): ?string
    {
        global $CFG;

        if (\defined('BEHAT_SITE_RUNNING')) {
            return self::TEST;
        }

        if (isset($CFG->debugdeveloper) && (bool) $CFG->debugdeveloper) {
            return self::DEV;
        }

        return null;
    }

    /**
     * Report the hint to the framework's `Environment`. The kernel calls it
     * when a plugin's kernel is created, before the build, so discovery,
     * `#[When]` and the dump key read the same environment.
     */
    public static function report(): void
    {
        Environment::reportHostHint(self::hint());
    }
}
