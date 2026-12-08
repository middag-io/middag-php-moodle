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
     * Whether the task ships switched off — the one column of a Moodle task row
     * that is neither a schedule nor dead, and so is not in the attribute.
     *
     * It is an argument rather than an attribute field on purpose.
     * `#[RecurringCommand]` says WHEN a command runs and every host reads it;
     * `disabled` is a column of Moodle's own task table and means nothing
     * elsewhere. Keeping it here also keeps it where the decision is made:
     * `db/tasks.php` is the file an installation edits, and a task switched off
     * by hand there must stay off across a plugin upgrade — before this it was
     * fixed at 0, so the row re-enabled it on every build.
     *
     * `blocking` deliberately gets no such argument. Moodle removed
     * `task_scheduled.blocking` in 4.4 (MDL-67667) and ignores the value, so a
     * knob for it would promise an exclusion the host no longer honours. The
     * key stays in the returned row, always 0, because that is the shape
     * `db/tasks.php` has always had. A command that must not run concurrently
     * takes a lock in its handler, which is also the only thing that still
     * holds once routing lets the handler run in a worker instead of in cron.
     *
     * @param class-string<AbstractRecurringCommandTask> $taskClass
     * @param bool                                       $disabled  true ships the task switched off; an installation enables it in the admin UI
     *
     * @return array{classname: string, blocking: int, minute: string, hour: string, day: string, month: string, dayofweek: string, disabled: int}
     *
     * @throws MoodleConfigurationException for a schedule Moodle's cron cannot express
     */
    public static function row(string $taskClass, bool $disabled = false): array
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
            'disabled' => $disabled ? 1 : 0,
        ];
    }
}
