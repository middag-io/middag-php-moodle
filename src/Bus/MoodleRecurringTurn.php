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
use core\lock\lock;
use core\lock\lock_config;
use core\task\manager;
use Middag\Framework\Bus\Contract\RecurringTurnInterface;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Throwable;

/**
 * The turn of a recurring command on Moodle: the lock that cron takes on the
 * scheduled task of the command ({@see AbstractRecurringCommandTask}), so a run
 * by hand and a run of cron never overlap. A declaration with no scheduled task
 * in the plugin has a lock of its own.
 *
 * A lock that does not answer does not stop the work.
 *
 * @internal
 */
final readonly class MoodleRecurringTurn implements RecurringTurnInterface
{
    /** The lock type of Moodle's cron. */
    private const string FACTORY = 'cron';

    public function __construct(private string $component) {}

    public function run(RecurringCommandDeclaration $declaration, Closure $work): bool
    {
        try {
            $lock = lock_config::get_lock_factory(self::FACTORY)->get_lock($this->resource($declaration), 0);
        } catch (Throwable) {
            $work();

            return true;
        }

        if (!$lock instanceof lock) {
            return false;
        }

        try {
            $work();
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * The name cron locks: the class of the task, with its leading backslash.
     */
    public function resource(RecurringCommandDeclaration $declaration): string
    {
        foreach (manager::load_scheduled_tasks_for_component($this->component) as $task) {
            if ($task instanceof AbstractRecurringCommandTask && $task::commandClass() === $declaration->commandClass) {
                return '\\' . $task::class;
            }
        }

        return 'middag_recurring_' . md5($this->component . "\0" . serialize($declaration));
    }
}
