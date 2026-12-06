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

use Middag\Moodle\Exception\MoodleConfigurationException;

/**
 * The row Moodle reads from `db/tasks.php` for a recurring command task.
 *
 * `db/tasks.php` is written by hand and calls {@see row()} once per task class.
 * The method reads the `#[RecurringCommand]` attribute of the task's command
 * class by reflection: it needs no container and boots no kernel, because
 * Moodle includes that file on install, on upgrade and on the scheduled-task
 * admin pages. A schedule changes only with a plugin version bump.
 *
 * @api
 */
final readonly class ScheduledTaskProjection
{
    /**
     * @param class-string<AbstractRecurringCommandTask> $taskClass
     *
     * @return array{classname: string, blocking: int, minute: string, hour: string, day: string, month: string, dayofweek: string, disabled: int}
     *
     * @throws MoodleConfigurationException for a schedule Moodle's cron cannot express
     */
    public static function row(string $taskClass): array
    {
        if (!is_subclass_of($taskClass, AbstractRecurringCommandTask::class)) {
            throw new MoodleConfigurationException(sprintf('%s is not a subclass of %s.', $taskClass, AbstractRecurringCommandTask::class));
        }

        $commandClass = $taskClass::commandClass();
        $fields = RecurringCommandRules::fields($commandClass, RecurringCommandRules::attributeOf($commandClass));

        return [
            'classname' => $taskClass,
            'blocking' => 0,
            'minute' => $fields['minute'],
            'hour' => $fields['hour'],
            'day' => $fields['day'],
            'month' => $fields['month'],
            'dayofweek' => $fields['dayofweek'],
            'disabled' => 0,
        ];
    }
}
