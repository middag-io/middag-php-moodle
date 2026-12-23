<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use Middag\Framework\Logging\FailSafeLogger;
use Middag\Framework\Logging\RedactingLogger;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\WrappedExceptionsInterface;
use Throwable;

/**
 * Writes the detail of a failed task in the log and returns its reference.
 *
 * Moodle writes the text of the exception a task throws in the log of that
 * task, which its reports show, and the `debuginfo` of a database exception
 * when debugging is on. The text can carry a credential, so a task throws a
 * fixed message with the reference and never the exception itself, not even as
 * the previous one. The detail holds the class, the text and the place of each
 * exception, with the known secrets removed, and a trace with no argument
 * values; the SQL and the parameters of a `debuginfo` are left out.
 *
 * @internal
 */
final class TaskFailure
{
    private const int MAX_EXCEPTIONS = 10;

    private function __construct() {}

    /**
     * @param string $what one sentence that says which task failed
     */
    public static function record(LoggerInterface $logger, string $level, string $what, Throwable $throwable): string
    {
        $reference = bin2hex(random_bytes(6));

        // The detail is part of the message, which the framework reads for secrets.
        (new FailSafeLogger(new RedactingLogger($logger, new DefaultSecretRedactor())))->log(
            $level,
            sprintf("%s Reference %s.\n%s", $what, $reference, self::detail($throwable)),
        );

        return $reference;
    }

    private static function detail(Throwable $throwable): string
    {
        $lines = [];

        foreach (array_slice(self::exceptions($throwable), 0, self::MAX_EXCEPTIONS) as $exception) {
            $error = get_object_vars($exception)['error'] ?? null;
            $lines[] = sprintf(
                '%s: %s%s in %s(%d)',
                $exception::class,
                mb_scrub($exception->getMessage(), 'UTF-8'),
                // What the database answered, in Moodle's own exceptions.
                is_string($error) && $error !== '' ? ' (' . mb_scrub($error, 'UTF-8') . ')' : '',
                $exception->getFile(),
                $exception->getLine(),
            );
        }

        foreach ($throwable->getTrace() as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s: %s%s%s()',
                $index,
                isset($frame['file']) ? sprintf('%s(%d)', $frame['file'], $frame['line'] ?? 0) : '[internal function]',
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'],
            );
        }

        return implode("\n", $lines);
    }

    /**
     * The exception and its previous ones, or those that Messenger wrapped.
     *
     * @return list<Throwable>
     */
    private static function exceptions(Throwable $throwable): array
    {
        $exceptions = [];

        for ($current = $throwable; $current instanceof Throwable; $current = $current->getPrevious()) {
            $wrapped = $current instanceof WrappedExceptionsInterface ? $current->getWrappedExceptions() : [];

            if ($wrapped !== []) {
                return array_merge($exceptions, ...array_values(array_map(self::exceptions(...), $wrapped)));
            }

            $exceptions[] = $current;
        }

        return $exceptions;
    }
}
