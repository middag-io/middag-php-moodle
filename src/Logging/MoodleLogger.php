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
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Framework\Logging\TraceLogger;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * PSR-3 logger adapter delegating to Moodle's debugging() function.
 *
 * This is the default LoggerInterface implementation registered in the
 * container. It serves as the PSR-3 entry point for services, loaders
 * and extensions that declare LoggerInterface as a dependency.
 *
 * Behavior by level:
 * - debug, info, notice, warning → debugging() only (respects $CFG->debug)
 * - error, critical, alert, emergency → debugging() + error_log() (always visible in production)
 *
 * The known secrets are removed from the context, the message and the text of
 * an exception before either is called, by the framework's `RedactingLogger`
 * with the redactor that the application binds.
 *
 * The error_log() fallback ensures that critical failures (boot errors,
 * infrastructure failures) are never silently lost in production where
 * Moodle's debug mode is typically disabled. This is an interim solution
 * until a file-based logger is implemented.
 *
 * With a {@see LogTrace}, each line ends with what it says: the id of the
 * request, the version and the environment of the plugin, and the event.
 *
 * Can be instantiated without the container (no required dependencies),
 * making it safe to use as a boot logger during kernel initialization.
 *
 * Public surface: consumers instantiate it as a boot logger before a container
 * exists, and register it for PSR-3 `LoggerInterface`.
 *
 * @api
 */
final class MoodleLogger extends AbstractLogger
{
    private readonly SecretRedactorInterface $redactor;

    /**
     * @param null|SecretRedactorInterface $redactor what hides the secrets; null uses the framework's list
     */
    public function __construct(private readonly ?LogTrace $trace = null, ?SecretRedactorInterface $redactor = null)
    {
        $this->redactor = $redactor ?? new DefaultSecretRedactor();
    }

    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $level_string = (string) $level;

        // The context by its keys first, then the finished line, which also
        // holds the text of an exception.
        $context = $this->redactor->redact($context);
        unset($context[TraceLogger::FIELD]);

        if ($this->trace instanceof LogTrace) {
            $context[TraceLogger::FIELD] = $this->trace->of((string) $message, $context);
        }

        $line = $this->format($level_string, (string) $message, $context);
        (new RedactingLogger(new DebuggingWriter(), $this->redactor))->log($level_string, $line);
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
                $replacements[$placeholder] = (string) $value;
                $used_keys[$key] = true;
            }
        }

        $interpolated = strtr($message, $replacements);

        // Append remaining context as key=value pairs
        $extra = array_diff_key($context, $used_keys);

        if ($extra !== []) {
            $pairs = [];

            foreach ($extra as $key => $value) {
                if ($value instanceof Throwable) {
                    $pairs[] = sprintf('%s=%s', $key, $value->getMessage());
                } elseif (is_scalar($value)) {
                    $pairs[] = sprintf('%s=%s', $key, $value);
                } elseif (is_array($value)) {
                    $pairs[] = sprintf('%s=%s', $key, json_encode($value, JSON_UNESCAPED_SLASHES));
                }
            }

            if ($pairs !== []) {
                $interpolated .= ' [' . implode(', ', $pairs) . ']';
            }
        }

        return sprintf('[middag.%s] %s', $level, $interpolated);
    }
}
