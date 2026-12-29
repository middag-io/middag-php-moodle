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

use Closure;
use core\task\adhoc_task;
use Middag\Framework\Bus\DeliveryPolicies;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Messenger\Envelope;

/**
 * Whether a queued row was started before and did not finish.
 *
 * Moodle writes `firststartingtime` when a row first starts and never clears
 * it, also when the process dies and no failure is recorded. A retry of the
 * Worker is a new row, so a row started twice had an earlier delivery lost.
 *
 * @internal
 */
final class LostDelivery
{
    /** The delay that Moodle gives a row at its first failure; it doubles at each other one. */
    private const int FIRST_DELAY = 60;

    /**
     * Says once for each row that its work may have run and runs again: the
     * worker that was lost could not say it.
     *
     * @param Closure(): DeliveryPolicies $policies asked only for a row that was lost
     */
    public static function tell(LoggerInterface $logger, Closure $policies, Envelope $envelope, string $transport, adhoc_task $task): void
    {
        $delay = (int) $task->get_fail_delay();

        if ($delay <= 0 || $delay > self::FIRST_DELAY || !self::of((int) $task->get_id())) {
            return;
        }

        $class = $envelope->getMessage()::class;
        $logger->warning(
            'A delivery of {class} on transport {transport} was lost and runs again; the work may have run.'
                . ($policies()->of($class)->onLostDeclared ? '' : ' The type does not say what to do: declare it with #[Delivery].'),
            ['class' => $class, 'transport' => $transport],
        );
    }

    public static function of(int $taskId): bool
    {
        global $DB;

        $row = $DB->get_record('task_adhoc', ['id' => $taskId]);

        if (!$row instanceof stdClass) {
            return false;
        }

        $first = (int) ($row->firststartingtime ?? 0);

        return $first > 0 && $first < (int) ($row->timestarted ?? 0);
    }
}
