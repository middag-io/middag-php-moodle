<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

/** The site of the cases, where nothing of another case is left. */
final class Site
{
    /** @var null|array<string, mixed> the settings of the site, before any case */
    private static ?array $settings = null;

    private static string $log = '';

    public static function clean(): void
    {
        global $CFG, $DB;

        if (self::$settings === null) {
            self::$settings = get_object_vars($CFG);
            self::$log = (string) ini_get('error_log');
        }

        foreach (array_diff_key(get_object_vars($CFG), self::$settings) as $name => $value) {
            unset($CFG->{$name});
        }

        foreach (self::$settings as $name => $value) {
            $CFG->{$name} = $value;
        }

        ini_set('error_log', self::$log);
        SiteProcess::settings([]);
        (new Tables())->remove();
        $DB->delete_records('task_adhoc');
        $DB->delete_records(CaseKernel::COMPONENT . '_failed');
        Composition::$adjust = null;
    }
}
