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

use Middag\Framework\Logging\FailSafeLogger;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Logging\RedactingLogger;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Framework\Logging\TraceLogger;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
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
 * Each `{key}` placeholder of the message is replaced by the context value of
 * that key when it is a scalar, null or a `Stringable` that is not a
 * `Throwable` (PSR-3); a placeholder without such a value stays as written,
 * and context entries without a placeholder are not written. With a
 * {@see LogTrace}, the line also says the id of the request, the version, the
 * environment and who acted, as `MoodleLogger` writes them.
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
    public function __construct(private readonly ?LogTrace $trace = null) {}

    /**
     * For where there is no container to ask, such as the failure of a start:
     * it hides what the framework hides by itself. With a container, the logger
     * of `Kernel::errorLogger()` also hides what the application asks to.
     */
    public static function filtered(): LoggerInterface
    {
        return new FailSafeLogger(new RedactingLogger(new self(), new DefaultSecretRedactor()));
    }

    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $line = sprintf('[middag.%s] %s', (string) $level, OneLine::of($this->interpolate((string) $message, $context)));

        if ($this->trace instanceof LogTrace) {
            $line .= sprintf(' [%s=%s]', TraceLogger::FIELD, json_encode($this->trace->of((string) $message, $context), JSON_UNESCAPED_SLASHES));
        }

        $exception = $context['exception'] ?? null;

        if ($exception instanceof Throwable) {
            $line .= ' ' . $this->describe($exception);
        }

        // phpcs:ignore -- error_log is intentional: the record must reach the server log without printing to the page.
        error_log($line);
    }

    /**
     * The PSR-3 placeholders of `$message`, replaced from the context.
     *
     * @param array<mixed> $context
     */
    private function interpolate(string $message, array $context): string
    {
        if (!str_contains($message, '{')) {
            return $message;
        }

        $replacements = [];

        foreach ($context as $key => $value) {
            if (\is_bool($value)) {
                $replacements['{' . $key . '}'] = $value ? 'true' : 'false';
            } elseif ($value === null) {
                $replacements['{' . $key . '}'] = 'null';
            } elseif (\is_float($value) && is_nan($value)) {
                // From PHP 8.5 on, to turn it into a text is a warning.
                $replacements['{' . $key . '}'] = 'NAN';
            } elseif (\is_scalar($value) || ($value instanceof Stringable && !$value instanceof Throwable)) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * Class, message, file, line and an argument-free trace, chain included.
     */
    private function describe(Throwable $exception): string
    {
        $text = sprintf('%s: %s in %s:%d', $exception::class, OneLine::of($exception->getMessage()), $exception->getFile(), $exception->getLine());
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
