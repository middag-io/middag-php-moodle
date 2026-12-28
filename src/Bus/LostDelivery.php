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

use stdClass;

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
