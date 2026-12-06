<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

/**
 * A temporary local cache directory for the container dump tests.
 */
final class DumpDirectory
{
    public static function create(): string
    {
        $directory = sys_get_temp_dir() . '/middag-localcache-' . bin2hex(random_bytes(6));
        mkdir($directory, 0o777, true);

        return $directory;
    }

    public static function remove(string $directory): void
    {
        if (is_dir($directory)) {
            exec('chmod -R u+w ' . escapeshellarg($directory) . ' && rm -rf ' . escapeshellarg($directory));
        }
    }
}
