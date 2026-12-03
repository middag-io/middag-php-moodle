<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Logging;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * PSR-3 logger that writes only to the PHP error log.
 *
 * Used for errors recorded while a response is being built: unlike
 * MoodleLogger, it never calls debugging(), which echoes into the page when
 * debugging is displayed and would corrupt the response (its status, its
 * headers and a JSON body).
 *
 * @internal
 */
final class ErrorLogLogger extends AbstractLogger
{
    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        // phpcs:ignore -- error_log is intentional: the record must reach the server log without printing to the page.
        error_log(sprintf('[middag.%s] %s', (string) $level, (string) $message));
    }
}
