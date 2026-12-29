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

use Middag\Framework\Logging\TraceLogger;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Hands a finished line to Moodle's debugging() and, for the levels an
 * operator must see in production, to PHP's error_log(). {@see MoodleLogger}
 * builds the line, and the framework's `RedactingLogger` stands between them.
 *
 * @internal
 */
final class DebuggingWriter extends AbstractLogger
{
    /**
     * PSR-3 level → Moodle debugging level mapping.
     */
    private const array LEVEL_MAP = [
        LogLevel::EMERGENCY => DEBUG_NORMAL,
        LogLevel::ALERT => DEBUG_NORMAL,
        LogLevel::CRITICAL => DEBUG_NORMAL,
        LogLevel::ERROR => DEBUG_NORMAL,
        LogLevel::WARNING => DEBUG_NORMAL,
        LogLevel::NOTICE => DEBUG_NORMAL,
        LogLevel::INFO => DEBUG_DEVELOPER,
        LogLevel::DEBUG => DEBUG_DEVELOPER,
    ];

    /**
     * PSR-3 levels that always write to PHP error_log(), regardless of Moodle debug config.
     */
    private const array CRITICAL_LEVELS = [
        LogLevel::EMERGENCY => true,
        LogLevel::ALERT => true,
        LogLevel::CRITICAL => true,
        LogLevel::ERROR => true,
    ];

    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $line = OneLine::of((string) $message);
        $trace = $context[TraceLogger::FIELD] ?? null;

        // After the text, which may have been cut: the id of the request stays.
        if (is_array($trace)) {
            $line .= sprintf(' [%s=%s]', TraceLogger::FIELD, json_encode($trace, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        }

        debugging($line, self::LEVEL_MAP[(string) $level] ?? DEBUG_DEVELOPER);

        if (isset(self::CRITICAL_LEVELS[(string) $level])) {
            // phpcs:ignore -- error_log is intentional for critical/emergency: debugging() alone does not guarantee server-level visibility (syslog/stderr) for production incidents.
            error_log($line);
        }
    }
}
