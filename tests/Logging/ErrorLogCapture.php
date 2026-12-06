<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use Closure;

/**
 * Runs a closure with PHP's `error_log` pointed at a temporary file and
 * returns what reached it.
 *
 * @internal
 */
final class ErrorLogCapture
{
    /**
     * @param Closure(): mixed $run
     */
    public static function during(Closure $run): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'middag-error-log');
        $previous = ini_set('error_log', $file);

        try {
            $run();

            return (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            @unlink($file);
        }
    }
}
