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

use InvalidArgumentException;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;

/**
 * PSR-3 logger that forwards a record to the inner logger only from a minimum
 * level up, and drops the records below it.
 *
 * The Moodle bootstrap wraps in it, with WARNING as the minimum, the logger of
 * Symfony's send and handle middleware of Messenger and of the worker: they
 * log every dispatch, every handled message and every worker stop at INFO,
 * which `MoodleLogger` turns into a `debugging()` call. A record with a level
 * outside PSR-3 is forwarded, so nothing unknown is lost. Without an inner
 * logger every record is dropped, as the wrapped services do with none.
 *
 * @internal
 */
final class MinimumLevelLogger extends AbstractLogger
{
    /** PSR-3 levels, from the most to the least severe. */
    private const array SEVERITY = [
        LogLevel::EMERGENCY => 0,
        LogLevel::ALERT => 1,
        LogLevel::CRITICAL => 2,
        LogLevel::ERROR => 3,
        LogLevel::WARNING => 4,
        LogLevel::NOTICE => 5,
        LogLevel::INFO => 6,
        LogLevel::DEBUG => 7,
    ];

    private readonly int $minimum;

    public function __construct(
        private readonly ?LoggerInterface $inner,
        string $minimumLevel = LogLevel::WARNING,
    ) {
        if (!isset(self::SEVERITY[$minimumLevel])) {
            throw new InvalidArgumentException(sprintf('"%s" is not a PSR-3 log level.', $minimumLevel));
        }

        $this->minimum = self::SEVERITY[$minimumLevel];
    }

    /**
     * @param string|Stringable $level
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $severity = self::SEVERITY[(string) $level] ?? null;

        if ($severity !== null && $severity > $this->minimum) {
            return;
        }

        $this->inner?->log($level, $message, $context);
    }
}
