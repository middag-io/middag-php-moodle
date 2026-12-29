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

use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Logging\RedactingLogger;
use Middag\Framework\Logging\TraceLogger;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * Makes the one line of a record for {@see MoodleLogger}, and gives it to the
 * {@see DebuggingWriter} through the framework's `RedactingLogger`, which reads
 * the finished line once more.
 *
 * @internal
 */
final class LineWriter extends AbstractLogger
{
    public function __construct(private readonly SecretRedactorInterface $redactor, private readonly ?LogTrace $trace) {}

    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        unset($context[TraceLogger::FIELD]);
        $line = $this->format((string) $level, (string) $message, $context);
        $trace = $this->trace instanceof LogTrace ? [TraceLogger::FIELD => $this->trace->of((string) $message, $context)] : [];

        (new RedactingLogger(new DebuggingWriter(), $this->redactor))->log((string) $level, $line, $trace);
    }

    /**
     * Format the log message with context.
     */
    private function format(string $level, string $message, array $context): string
    {
        // Interpolate {placeholder} from context (PSR-3 spec)
        $replacements = [];
        $used_keys = [];

        foreach ($context as $key => $value) {
            $placeholder = '{' . $key . '}';

            if (str_contains($message, $placeholder) === false) {
                continue;
            }

            if ($key === 'exception' && $value instanceof Throwable) {
                $replacements[$placeholder] = $value->getMessage();
                $used_keys[$key] = true;

                continue;
            }

            if (is_scalar($value) || $value instanceof Stringable) {
                $replacements[$placeholder] = (string) $this->marked($value);
                $used_keys[$key] = true;
            }
        }

        $interpolated = strtr($message, $replacements);

        // Append remaining context as key=value pairs
        $extra = array_diff_key($context, $used_keys);

        // The trace has these names, and nobody has to guess which one is the application's.
        if ($this->trace instanceof LogTrace) {
            $extra = LogTrace::withoutItsNames($message, $extra);
        }

        if ($extra !== []) {
            $pairs = [];

            foreach ($extra as $key => $value) {
                if ($value instanceof Throwable) {
                    $pairs[] = sprintf('%s=%s', $key, $value->getMessage());
                } elseif (is_scalar($value)) {
                    $pairs[] = sprintf('%s=%s', $key, $this->marked($value));
                } elseif ($value !== null) {
                    $pairs[] = sprintf('%s=%s', $key, $this->json($value));
                }
            }

            if ($pairs !== []) {
                $interpolated .= ' [' . implode(', ', $pairs) . ']';
            }
        }

        return sprintf('[middag.%s] %s', $level, $interpolated);
    }

    /**
     * An object that JSON has nothing to say about leaves its class, so the line
     * shows that there was a value. A class with no name has the path of its file in
     * the one that PHP gives it, and `get_debug_type()` leaves it out.
     */
    private function json(mixed $value): string
    {
        $value = $this->marked($value);

        if (is_string($value)) {
            return $value;
        }

        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return is_object($value) && ($json === false || in_array($json, ['{}', 'null', '0'], true)) ? sprintf('[%s]', get_debug_type($value)) : (string) $json;
    }

    /**
     * JSON has no form for a resource, open or closed, nor for a number that is not
     * finite. From PHP 8.5 on, to turn NAN into a text is a warning.
     */
    private function marked(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => array_map($this->marked(...), $value),
            is_float($value) && is_nan($value) => 'NAN',
            is_float($value) && is_infinite($value) => $value > 0 ? 'INF' : '-INF',
            $value === null, is_scalar($value), is_object($value) => $value,
            default => sprintf('[%s]', gettype($value)),
        };
    }
}
