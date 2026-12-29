<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the turn of a schedule is not taken' => [
        'by' => ['t19'],
        ['src/Bus/MoodleRecurringTurn.php', 'if (!$lock instanceof lock) {', 'if (false) {'],
        ['src/Bus/MoodleRecurringTurn.php', '            $lock->release();', '            $lock && $lock->release();'],
    ],
    'the task of Moodle starts nothing' => [
        'by' => ['t01', 't04'],
        ['src/Bus/AbstractRecurringCommandTask.php', '$bus->dispatch(new Envelope($declarations[0]->createCommand(), [new UserContextStamp(null)]));', ''],
    ],
    'who is told to run it is not the turn of the schedule' => [
        'by' => ['t19'],
        ['src/Bus/MoodleRecurringTurn.php', "return '\\\\' . \$task::class;", "return 'another';"],
    ],
];
