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
use Throwable;

/**
 * PSR-3 logger that writes only to the PHP error log.
 *
 * Used for errors recorded while a response is being built: unlike
 * MoodleLogger, it never calls debugging(), which echoes into the page when
 * debugging is displayed and would corrupt the response (its status, its
 * headers and a JSON body).
 *
 * An `exception` context entry is recorded as class, message, file and line,
 * plus a trace in `getTraceAsString()` layout without argument values: a
 * frame's arguments can carry credentials or tokens when
 * `zend.exception_ignore_args` is off. No other part of the record carries an
 * argument.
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
        $line = sprintf('[middag.%s] %s', (string) $level, (string) $message);

        $exception = $context['exception'] ?? null;

        if ($exception instanceof Throwable) {
            $line .= ' ' . $this->describe($exception);
        }

        // phpcs:ignore -- error_log is intentional: the record must reach the server log without printing to the page.
        error_log($line);
    }

    /**
     * Class, message, file, line and an argument-free trace, chain included.
     */
    private function describe(Throwable $exception): string
    {
        $text = sprintf('%s: %s in %s:%d', $exception::class, $exception->getMessage(), $exception->getFile(), $exception->getLine());
        $text .= "\nStack trace:\n" . $this->trace($exception);

        $previous = $exception->getPrevious();

        if ($previous instanceof Throwable) {
            $text .= "\nPrevious: " . $this->describe($previous);
        }

        return $text;
    }

    /**
     * Same layout as Throwable::getTraceAsString(), with no argument values.
     */
    private function trace(Throwable $exception): string
    {
        $lines = [];

        foreach ($exception->getTrace() as $index => $frame) {
            $where = isset($frame['file']) ? sprintf('%s(%d)', $frame['file'], $frame['line'] ?? 0) : '[internal function]';
            $callable = ($frame['class'] ?? '') . ($frame['type'] ?? '') . $frame['function'];
            $lines[] = sprintf('#%d %s: %s()', $index, $where, $callable);
        }

        $lines[] = sprintf('#%d {main}', count($lines));

        return implode("\n", $lines);
    }
}
