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

use core\session\manager;
use core\task\scheduled_task;
use LogicException;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Observability\ErrorReports;
use Middag\Moodle\Runtime\Kernel;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Runs the one recurring command a Moodle scheduled task stands for.
 *
 * A plugin subclass implements `get_name()`, {@see commandClass()} and
 * {@see kernelClass()}, and lists itself in the hand-written `db/tasks.php`
 * through {@see ScheduledTaskProjection::row()}. `execute()` finds the
 * command's declaration in the catalog and dispatches a new command on the
 * default bus; routing decides whether it runs inline or is queued. While a
 * queued run waits or runs, the next one is skipped, with a warning
 * ({@see QueuedTurns}).
 *
 * The command is system work and runs as no user (MDL-027, item 18): it is
 * dispatched with an explicit `UserContextStamp(null)`, so a queued command
 * runs as the empty user too, and an inline handler runs while `$USER` is the
 * empty user (id 0), not the cron user, who is the administrator. The cron
 * user is put back afterwards.
 *
 * A scheduled task has no Symfony retry in front of it, so an exception from an
 * inline handler, or from the send of a queued command, fails the task and
 * Moodle records the failure. Moodle writes the text of what a task throws in
 * its own task log, so the task throws a fixed message with the class of the
 * exception and a reference, and the detail is in the log at `error`. When the
 * bus wraps exactly one exception in a `HandlerFailedException`, the class is
 * the nested one.
 *
 * @api
 */
abstract class AbstractRecurringCommandTask extends scheduled_task
{
    /**
     * The command class this task's schedule dispatches.
     *
     * @return class-string
     *
     * @api
     */
    abstract public static function commandClass(): string;

    final public function execute(): void
    {
        $kernel = static::kernelClass();
        $command = static::commandClass();

        $catalog = $kernel::get(RecurringCommandCatalog::class);
        $declarations = array_values(array_filter(
            $catalog->all(),
            static fn (RecurringCommandDeclaration $declaration): bool => $declaration->commandClass === $command,
        ));

        if (count($declarations) !== 1) {
            throw new LogicException(sprintf(
                'The catalog of %s holds %d declarations of %s; a scheduled task needs exactly one.',
                $kernel,
                count($declarations),
                $command,
            ));
        }

        $bus = $kernel::get('messenger.bus.default');

        if (!$bus instanceof MessageBusInterface) {
            throw new LogicException(sprintf('The default bus of %s is not a Messenger bus.', $kernel));
        }

        global $CFG, $USER;

        $previous = $USER;
        $empty = new stdClass();
        $empty->id = 0;
        $empty->mnethostid = $CFG->mnet_localhost_id ?? 1;
        manager::set_user($empty);

        try {
            // Cron has the lock of the task, which is the turn of this process.
            $sent = $kernel::get(QueuedTurns::class)->run($declarations[0], static function () use ($bus, $declarations): void {
                $bus->dispatch($declarations[0]->createEnvelope()->with(new UserContextStamp(null)));
            });

            if (!$sent) {
                $kernel::errorLogger()->warning(sprintf('The recurring command %s did not run now: the run before is in the queue, or did not end.', $command));
            }
        } catch (Throwable $throwable) {
            // No worker runs this work, so no event tells the tool of errors.
            $kernel::get(ErrorReports::class)->ofWorkWithNoWorker($throwable);

            $wrapped = $throwable instanceof HandlerFailedException ? $throwable->getWrappedExceptions() : [];
            $cause = count($wrapped) === 1 ? reset($wrapped) : $throwable;
            $reference = TaskFailure::record($kernel::errorLogger(), LogLevel::ERROR, sprintf('The recurring command %s failed (%s).', $command, $cause::class), $cause);

            throw new RuntimeException(sprintf(
                'The recurring command %s failed (%s). The detail is in the log, under the reference %s.',
                $command,
                get_debug_type($cause),
                $reference,
            ));
        } finally {
            manager::set_user($previous);
        }
    }

    /**
     * The plugin's kernel class.
     *
     * @return class-string<Kernel>
     *
     * @api
     */
    abstract protected static function kernelClass(): string;
}
