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
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\DeliveryPolicies;
use Middag\Framework\Bus\Enum\OnLost;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Runtime\Kernel;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Throwable;

/**
 * Runs one queued envelope of a {@see MoodleAdhocTransport} under Moodle's cron.
 *
 * A plugin extends it once per queued transport and implements
 * {@see kernelClass()}. `execute()` reads the plugin's `WorkerFactory` and
 * `CommandSerializer` through the kernel, decodes the row, and drives the
 * Symfony Worker over a receiver that yields that one envelope under the
 * transport's name, so the official retry and failure listeners are the only
 * retry and failure logic. The task adds none and never rethrows to get
 * Moodle's retry, with two exceptions: the boot of the kernel failed, or the
 * send to the retry or the failure transport failed. In both the message was
 * not delivered anywhere else, and Moodle's own fail delay redelivers the
 * untouched row (12 attempts by default). Moodle writes the text of what a task
 * throws in its own task log, so for the failed send the task throws a fixed
 * message with a reference, and the detail is in the `critical` line.
 *
 * A row that cannot be decoded is logged without its payload, kept in the
 * plugin's failure table when it has one, and completed. A row whose user stamp
 * is not accepted, or differs from the user of a task queued with one, is
 * logged and completed. The task carries no user: the user travels in the
 * envelope, and the Worker's `MoodleUserContextMiddleware` applies it while
 * the message is handled; with no stamp, or a null one, the message runs with
 * no user, never as the cron user (MDL-027, item 5).
 *
 * @api
 */
abstract class AbstractMessengerAdhocTask extends adhoc_task
{
    /** Between two looks at what Moodle gave up on, in one process of cron. */
    private const int GIVEN_UP_SECONDS = 60;

    /** What Moodle waits before it runs a failed row again: this, then twice as long each time. */
    private const int FIRST_DELAY = 60;

    private const int LONGEST_DELAY = 86_400;

    /** @var array<class-string<Kernel>, int> */
    private static array $lookedAt = [];

    final public function execute(): void
    {
        $this->runMessage();
        self::keepGivenUp(static::kernelClass());
    }

    /**
     * The plugin's kernel class: a task is a "system" callback, is not gated
     * and reaches services only through ids tagged `middag.host_entry`.
     *
     * @return class-string<Kernel>
     *
     * @api
     */
    abstract protected static function kernelClass(): string;

    /**
     * Moodle deletes after four weeks a row that spent its attempts, so it goes
     * to the failure table also when nobody lists the failures. One look in a
     * minute, because each one reads the queue. Nothing here fails the task.
     *
     * @param class-string<Kernel> $kernel
     */
    private static function keepGivenUp(string $kernel): void
    {
        $now = MoodleClock::time();

        if ($now - (self::$lookedAt[$kernel] ?? 0) < self::GIVEN_UP_SECONDS) {
            return;
        }

        self::$lookedAt[$kernel] = $now;

        try {
            $kernel::get(UnreadableRows::class)->takeGivenUp($kernel::get(GivenUpTasks::class));
        } catch (ServiceNotFoundException) {
            // A plugin with no failure table of this library.
        } catch (Throwable $throwable) {
            // The message of this task is done: failing here, Moodle would run it again.
            $kernel::errorLogger()->error(sprintf('What Moodle gave up on was not kept (%s). The next run of the queue tries again.', $throwable::class));
        }
    }

    private function runMessage(): void
    {
        $kernel = static::kernelClass();
        $taskId = (int) $this->get_id();

        try {
            $factory = $kernel::get(WorkerServices::FACTORY_ID);
            $serializer = $kernel::get(CommandSerializer::class);
        } catch (KernelBootException $kernelBootException) {
            if (!$kernelBootException->isRepeat()) {
                // Built without the container: the boot is what failed.
                ErrorLogLogger::filtered()->critical(sprintf(
                    'The kernel of %s failed to boot for the adhoc task %d (%s, caused by %s).',
                    $kernelBootException->kernelClass(),
                    $taskId,
                    $kernelBootException::class,
                    ($kernelBootException->getPrevious() ?? $kernelBootException)::class,
                ));
            }

            throw $kernelBootException;
        }

        if (!$factory instanceof WorkerFactory) {
            throw new RuntimeException(sprintf('The kernel of %s does not provide the worker factory.', $kernel));
        }

        $data = json_decode($this->get_custom_data_as_string(), true);
        $transport = is_array($data) ? ($data[MoodleAdhocTransport::TRANSPORT_KEY] ?? null) : null;

        if (!is_string($transport) || $transport === '') {
            $this->keepUnreadable($kernel, '');
            $this->rowProblem($kernel, $taskId, 'the custom data names no transport');

            return;
        }

        try {
            $envelope = $serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);

            if ($envelope->getMessage() instanceof MessageDecodingFailedException) {
                throw new RuntimeException('The row could not be decoded.');
            }
        } catch (Throwable $throwable) {
            $this->keepUnreadable($kernel, $transport);
            $this->rowProblem($kernel, $taskId, sprintf('the row could not be decoded (%s)', $throwable::class), $transport);

            return;
        }

        try {
            $stamped = AdhocUserId::ofEnvelope($envelope);
        } catch (Throwable) {
            self::turns($kernel)?->ended($envelope, $transport);
            $this->rowProblem($kernel, $taskId, sprintf('the user context id is not accepted (%s)', AdhocUserId::stampType($envelope)), $transport);

            return;
        }

        if (!AdhocUserId::agrees($stamped, $this)) {
            self::turns($kernel)?->ended($envelope, $transport);
            $this->rowProblem($kernel, $taskId, 'the user of the envelope differs from the user of the task', $transport);

            return;
        }

        if ($this->waitsForAPerson($kernel, $envelope)) {
            $kernel::get(UnreadableRows::class)->hold($envelope, $transport);
            self::turns($kernel)?->ended($envelope, $transport);
            $this->rowProblem($kernel, $taskId, 'an earlier delivery was lost, and its type waits for a person', $transport);

            return;
        }

        LostDelivery::tell($kernel::errorLogger(), static fn (): DeliveryPolicies => $kernel::get(DeliveryPolicies::class), $envelope, $transport, $this);

        $receiver = new OneEnvelopeReceiver($envelope->with(new TransportMessageIdStamp($taskId)));

        try {
            $factory->run(
                [$transport => $receiver],
                new WorkerRunOptions(messageLimit: 1, stopWhenIdle: true, sleepMicroseconds: 0),
            );
        } catch (Throwable $throwable) {
            $this->tellTheTurn($kernel, $envelope, $transport);

            throw $this->plumbingFailure($kernel, $envelope, $taskId, $throwable);
        }
    }

    /**
     * An earlier run of this row died, or could not hand the message on. A plugin with no failure table of this library
     * has nowhere to hold it, so it runs.
     *
     * @param class-string<Kernel> $kernel
     */
    private function waitsForAPerson(string $kernel, Envelope $envelope): bool
    {
        try {
            $kernel::get(UnreadableRows::class);
        } catch (ServiceNotFoundException) {
            return false;
        }

        return $kernel::get(DeliveryPolicies::class)->of($envelope->getMessage())->onLost === OnLost::Hold
            && LostDelivery::of((int) $this->get_id());
    }

    /**
     * A plugin with no failure table of this library has only the log line.
     * A table that does not accept the row fails the task, and Moodle retries.
     *
     * @param class-string<Kernel> $kernel
     */
    private function keepUnreadable(string $kernel, string $transport): void
    {
        try {
            $rows = $kernel::get(UnreadableRows::class);
        } catch (ServiceNotFoundException) {
            return;
        }

        $rows->keep($this->get_custom_data_as_string(), $transport);
    }

    /**
     * What throws here goes back to the queue of Moodle, that runs it again
     * after its delay, or never when this was the last attempt.
     *
     * @param class-string<Kernel> $kernel
     */
    private function tellTheTurn(string $kernel, Envelope $envelope, string $transport): void
    {
        if ($this->get_attempts_available() === 1) {
            self::turns($kernel)?->ended($envelope, $transport);

            return;
        }

        $delay = (int) $this->get_fail_delay();
        self::turns($kernel)?->goesOn($envelope, $delay === 0 ? self::FIRST_DELAY : min(self::LONGEST_DELAY, 2 * $delay));
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private static function turns(string $kernel): ?QueuedTurns
    {
        try {
            return $kernel::get(QueuedTurns::class);
        } catch (ServiceNotFoundException) {
            return null;
        }
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function rowProblem(string $kernel, int $taskId, string $reason, ?string $transport = null): void
    {
        $kernel::errorLogger()->error(sprintf(
            'The adhoc task %d%s was completed without running: %s.',
            $taskId,
            $transport === null ? '' : sprintf(' of the transport "%s"', $transport),
            $reason,
        ));
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function plumbingFailure(string $kernel, Envelope $envelope, int $taskId, Throwable $throwable): TransportException
    {
        $reference = TaskFailure::record($kernel::errorLogger(), LogLevel::CRITICAL, sprintf(
            'The adhoc task %d could not hand the message %s to a retry or failure transport (%s); Moodle redelivers the row.',
            $taskId,
            $envelope->getMessage()::class,
            $throwable::class,
        ), $throwable);

        return new TransportException(sprintf(
            'The adhoc task %d could not hand its message to a retry or failure transport (%s). The detail is in the log, under the reference %s.',
            $taskId,
            get_debug_type($throwable),
            $reference,
        ));
    }
}
