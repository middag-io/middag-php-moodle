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
use Middag\Framework\Logging\FailSafeLogger;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Logging\RedactingLogger;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Psr\Log\AbstractLogger;
use Stringable;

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
        // What is hidden, a list that contains itself and a value that breaks when
        // it is read are of the framework, for the fields as for the finished line.
        // No value of a field stops who writes.
        (new FailSafeLogger(new RedactingLogger(new LineWriter($this->redactor, $this->trace), $this->redactor)))->log($level, $message, $context);
    }
}
