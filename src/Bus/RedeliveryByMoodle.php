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

use core\task\adhoc_task;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Symfony\Component\Messenger\Envelope;

/**
 * Tells the turn of a recurring command about a row that goes back to the
 * queue of Moodle, which no event of the worker says.
 *
 * @internal
 */
final class RedeliveryByMoodle
{
    /** What Moodle waits before it runs a failed row again: this, then twice as long each time. */
    private const int FIRST_DELAY = 60;

    private const int LONGEST_DELAY = 86_400;

    /**
     * Called before Moodle takes the row back: it runs the row again after its
     * delay, or never when this was the last attempt.
     */
    public static function tell(?QueuedTurns $turns, adhoc_task $task, Envelope $envelope, string $transport): void
    {
        if ($task->get_attempts_available() === 1) {
            $turns?->ended($envelope, $transport);

            return;
        }

        $delay = (int) $task->get_fail_delay();
        $turns?->goesOn($envelope, $delay === 0 ? self::FIRST_DELAY : min(self::LONGEST_DELAY, 2 * $delay));
    }
}
