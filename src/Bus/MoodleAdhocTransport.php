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

use core\session\manager as SessionManager;
use core\task\adhoc_task;
use core\task\manager;
use LogicException;
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Contract\CommandInterface;
use Middag\Framework\Bus\DeliveryPolicies;
use Middag\Framework\Bus\Enum\OnLost;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;
use Middag\Moodle\Exception\LoginAsDispatchException;
use Middag\Moodle\Logging\ErrorLogLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Throwable;

/**
 * A Messenger transport over Moodle's adhoc task queue.
 *
 * `send()` queues one adhoc task per envelope. The task's custom data is the
 * envelope encoded by the serializer (`body` and `headers`) plus the key
 * `transport` with the name the transport is registered under. A `DelayStamp`
 * sets the next run time. The task carries no user: a `UserContextStamp`
 * travels in the envelope, and the Worker's `MoodleUserContextMiddleware`
 * applies it while the message is handled (MDL-027, item 5). Under login-as,
 * outside a CLI script, an envelope whose stamp names a user is refused with
 * {@see LoginAsDispatchException} and nothing is queued (item 5b).
 *
 * In production cron consumes the queue: it claims a due row and runs
 * {@see AbstractMessengerAdhocTask}. The receive side here serves a
 * plugin tick that drains the transport from its own CLI script
 * ({@see drain()}) and the conformance kit. Both paths take Moodle's own lock
 * on the row, so a row never runs under cron and under a tick at once.
 *
 * The transport has no destructor. A row that was claimed and neither acked
 * nor rejected goes back through {@see releaseUnacked()}, which the tick calls
 * in a `finally`. A tick whose process dies before that `finally` leaves its
 * claimed rows marked as running: Moodle takes them back into the queue only
 * when its `cleanup_metadata` task finds them stale (one hour or more after
 * they started), as it does for a cron process that died.
 *
 * A tick refuses to run inside a Moodle task ({@see drain()}).
 *
 * @api
 */
final class MoodleAdhocTransport implements TransportInterface
{
    /** The custom data key that carries the transport name. */
    public const string TRANSPORT_KEY = 'transport';

    /** @var array<int, array{adhoc_task, Envelope}> rows claimed by get() and not yet acked or rejected, by task id */
    private array $claimed = [];

    /**
     * @param class-string<AbstractMessengerAdhocTask> $taskClass the task that runs one envelope
     * @param string                                   $name      the name the transport is registered under
     */
    public function __construct(
        private readonly AdhocServiceInterface $adhocService,
        private readonly string $taskClass,
        private readonly string $name,
        private readonly SerializerInterface $serializer = new CommandSerializer(),
        private readonly ?LoggerInterface $logger = null,
        private readonly ?UnreadableRows $unreadable = null,
        private readonly ?DeliveryPolicies $policies = null,
        private readonly ?QueuedTurns $turns = null,
    ) {}

    public function send(Envelope $envelope): Envelope
    {
        $message = $envelope->getMessage();

        if (!$message instanceof CommandInterface) {
            throw new InvalidArgumentException(sprintf(
                'The transport "%s" only carries %s messages; got %s.',
                $this->name,
                CommandInterface::class,
                $message::class,
            ));
        }

        // The stamp is checked here, so a refused id never queues, but the task
        // carries no user: cron deletes a task whose user is no longer active
        // before it runs, which would lose the message without the failure
        // transport. The user travels in the envelope, and the Worker's
        // MoodleUserContextMiddleware checks it (MDL-027, item 5).
        $userId = AdhocUserId::ofEnvelope($envelope);

        // An explicit stamp wins over the user context, so code under login-as
        // could name a user and have the message run later as that user, with
        // no limit: only the entry itself, with its two names and its limit,
        // is queued, also from the work that cron runs for that entry (MDL-027,
        // item 5b).
        if ($userId !== null && SessionManager::is_loggedinas() && !$this->carriesTheEntry($envelope, $userId)) {
            throw new LoginAsDispatchException(sprintf(
                'The transport "%s" does not queue work for a user while an administrator is logged in as another user, without the limit of that entry.',
                $this->name,
            ));
        }

        $data = $this->serializer->encode($envelope) + [self::TRANSPORT_KEY => $this->name];

        $task = $this->adhocService->create($this->taskClass, $data);

        $delay = $envelope->last(DelayStamp::class);

        if ($delay instanceof DelayStamp && $delay->getDelay() > 0) {
            // Moodle's clock, rounded up to a whole second.
            $task->set_next_run_time(MoodleClock::time() + (int) ceil($delay->getDelay() / 1000));
        }

        if (!$this->adhocService->queue($task)) {
            throw new TransportException(sprintf('Moodle did not queue the adhoc task of the transport "%s".', $this->name));
        }

        return $envelope;
    }

    /**
     * Claim the next due row of the task class and yield its envelope.
     *
     * A row the transport refuses (it cannot be decoded, its `transport` key
     * names another transport, or its user stamp differs from the user of a
     * task queued with one) is logged and completed, and the next due row is
     * claimed in its place: a poison row never ends a tick.
     *
     * @return iterable<Envelope>
     */
    public function get(): iterable
    {
        $refreshed = false;

        while (true) {
            $task = manager::get_next_adhoc_task(MoodleClock::time(), true, $this->taskClass);

            if (!$task instanceof adhoc_task && !$refreshed) {
                // Moodle keeps a per-process queue of candidate rows and only
                // rebuilds it when the number of queued classes changes: a row
                // queued since it was built is found once the queue is reset.
                // The cost: an idle poll asks for the candidates twice. The
                // queue is Moodle's protected state, so it is not read to skip
                // the reset when it is already empty.
                manager::reset_state();
                $refreshed = true;

                continue;
            }

            if (!$task instanceof adhoc_task) {
                return [];
            }

            // As cron does: the row records its start, host and process, so
            // Moodle's running-task report and stuck-task cleanup see it.
            manager::adhoc_task_starting($task);
            $id = (int) $task->get_id();
            $envelope = $this->decode($task, $id);

            if ($envelope instanceof Envelope) {
                $this->claimed[$id] = [$task, $envelope];

                return [$envelope->with(new TransportMessageIdStamp($id))];
            }

            manager::adhoc_task_complete($task);
        }
    }

    public function ack(Envelope $envelope): void
    {
        $this->finish($envelope);
    }

    public function reject(Envelope $envelope): void
    {
        $this->finish($envelope);
    }

    /**
     * Hand every claimed row that was neither acked nor rejected back to Moodle.
     *
     * Moodle reschedules the row with its fail delay and releases its lock, so
     * the message is due again later. Safe to call when nothing is claimed.
     */
    public function releaseUnacked(): void
    {
        $claimed = $this->claimed;
        $this->claimed = [];

        foreach ($claimed as [$task, $envelope]) {
            RedeliveryByMoodle::tell($this->turns, $task, $envelope, $this->name);
            manager::adhoc_task_failed($task);
        }
    }

    /**
     * Run a tick: consume this transport through the Worker and give back what was left unacked.
     *
     * @throws LogicException outside a CLI script: a web request must not switch the Moodle user
     * @throws LogicException inside a running Moodle task: the tick would replace the task Moodle records as running
     */
    public function drain(WorkerFactory $factory, WorkerRunOptions $options): void
    {
        CliGuard::require('MoodleAdhocTransport::drain()');

        if (manager::$runningtask !== null) {
            throw new LogicException(sprintf(
                'MoodleAdhocTransport::drain() cannot run inside the Moodle task %s: each row the tick claims would replace the task Moodle records as running. Run the tick from its own CLI script.',
                get_debug_type(manager::$runningtask),
            ));
        }

        try {
            $factory->run([$this->name => $this], $options);
        } finally {
            $this->releaseUnacked();
        }
    }

    private function carriesTheEntry(Envelope $envelope, int $userId): bool
    {
        global $USER;

        $entry = $envelope->last(UserContextStamp::class)?->getImpersonation();

        return $entry instanceof Impersonation
            && $userId === (int) $USER->id
            && (string) $entry->actorId === (string) $USER->realuser
            && (string) ($entry->limit['context'] ?? '') === (string) ($USER->loginascontext->id ?? '');
    }

    private function finish(Envelope $envelope): void
    {
        $stamp = $envelope->last(TransportMessageIdStamp::class);
        $id = $stamp instanceof TransportMessageIdStamp ? $stamp->getId() : null;
        $task = is_int($id) ? ($this->claimed[$id][0] ?? null) : null;

        if (!is_int($id) || !$task instanceof adhoc_task) {
            throw new TransportException(sprintf('The transport "%s" holds no claimed row for this envelope.', $this->name));
        }

        unset($this->claimed[$id]);
        manager::adhoc_task_complete($task);
    }

    /**
     * A row the table does not accept goes back to Moodle, to be tried again.
     *
     * @param null|Envelope $held the message of a row that waits for a person; null for a row that cannot be read
     */
    private function keep(adhoc_task $task, ?Envelope $held = null): void
    {
        try {
            $held instanceof Envelope
                ? $this->unreadable?->hold($held, $this->name)
                : $this->unreadable?->keep($task->get_custom_data_as_string(), $this->name);
        } catch (TransportException $transportException) {
            if ($held instanceof Envelope) {
                RedeliveryByMoodle::tell($this->turns, $task, $held, $this->name);
            }

            manager::adhoc_task_failed($task);

            throw $transportException;
        }
    }

    /**
     * The envelope of a row, or null for a row the transport refuses (logged, no payload).
     */
    private function decode(adhoc_task $task, int $id): ?Envelope
    {
        $data = json_decode($task->get_custom_data_as_string(), true);

        try {
            if (!is_array($data)) {
                throw new InvalidArgumentException('The custom data is not an object.');
            }

            $envelope = $this->serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);

            if ($envelope->getMessage() instanceof MessageDecodingFailedException) {
                throw new InvalidArgumentException('The row could not be decoded.');
            }
        } catch (Throwable $throwable) {
            $this->keep($task);
            $this->logger()->error(sprintf(
                'The transport "%s" rejected the adhoc row %d: %s.',
                $this->name,
                $id,
                $throwable::class,
            ));

            return null;
        }

        // The turn knows the row by the transport that it was sent to.
        $transport = $data[self::TRANSPORT_KEY] ?? null;
        $sentTo = is_string($transport) ? $transport : $this->name;

        try {
            $stamped = AdhocUserId::ofEnvelope($envelope);
        } catch (Throwable $throwable) {
            $this->turns?->ended($envelope, $sentTo);
            $this->logger()->error(sprintf(
                'The transport "%s" rejected the adhoc row %d: %s.',
                $this->name,
                $id,
                $throwable::class,
            ));

            return null;
        }

        if ($transport !== $this->name) {
            $this->turns?->ended($envelope, $sentTo);
            $this->logger()->error(sprintf(
                'The transport "%s" rejected the adhoc row %d: the row belongs to another transport.',
                $this->name,
                $id,
            ));

            return null;
        }

        if (!AdhocUserId::agrees($stamped, $task)) {
            $this->turns?->ended($envelope, $this->name);
            $this->logger()->error(sprintf(
                'The transport "%s" rejected the adhoc row %d: the user of the envelope differs from the user of the task.',
                $this->name,
                $id,
            ));

            return null;
        }

        if ($this->unreadable instanceof UnreadableRows
            && $this->policies?->of($envelope->getMessage())->onLost === OnLost::Hold
            && LostDelivery::of($id)
        ) {
            $this->keep($task, $envelope);
            $this->turns?->ended($envelope, $this->name);
            $this->logger()->error(sprintf(
                'The transport "%s" held the adhoc row %d: an earlier delivery was lost, and its type waits for a person.',
                $this->name,
                $id,
            ));

            return null;
        }

        LostDelivery::tell($this->logger(), fn (): DeliveryPolicies => $this->policies ?? new DeliveryPolicies(), $envelope, $this->name, $task);

        return $envelope;
    }

    private function logger(): LoggerInterface
    {
        return $this->logger ?? ErrorLogLogger::filtered();
    }
}
