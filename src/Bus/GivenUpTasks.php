<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use core\lock\lock;
use core\lock\lock_config;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Throwable;

/**
 * The messages of a plugin whose adhoc task has no attempt left.
 *
 * Moodle stops running such a row and deletes it after its retention. A row
 * that cannot be read stays where Moodle left it.
 *
 * @internal
 */
final readonly class GivenUpTasks
{
    /** How many messages one task of the queue moves, so its own work does not wait. */
    public const int BATCH = 50;

    /** How many rows it reads to find them. */
    public const int READ = 500;

    /** The setting of the plugin with the row where the last look stopped, when it did not see all of them. */
    private const string STOPPED_AT = 'middag_given_up_stopped_at';

    /** The setting of the plugin with when the log last had how many rows stay. */
    private const string TOLD_AT = 'middag_given_up_told_at';

    private const int ONE_DAY = 86_400;

    public function __construct(
        private string $component,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private ?QueuedTurns $turns = null,
    ) {}

    /**
     * All of them, for who lists the failures: each one that stays has its line
     * in the log. A failure here never hides what the failures already hold.
     */
    public function moveInto(SenderInterface $failures): void
    {
        foreach ($this->after(0, 0) ?? [] as $task) {
            // One row that cannot be moved never holds the others back.
            try {
                $this->move($task, $failures);
            } catch (Throwable $throwable) {
                $this->logger->error(sprintf('The adhoc task %d, which Moodle gave up, stays where it is (%s).', (int) $task->id, $throwable::class));
            }
        }
    }

    /**
     * Some of them, the oldest first, for the cron. A row that stays does not
     * count as one that moved, and the next look goes on from where this one
     * stopped reading, so the ones that stay never hide the others. The log has
     * how many of the ones it read stay, once a day in the site.
     */
    public function moveSomeInto(SenderInterface $failures): void
    {
        $started = (int) get_config($this->component, self::STOPPED_AT);
        $last = $started;
        $read = 0;
        $moved = 0;
        $stay = 0;

        do {
            $page = $this->after($last, self::BATCH);

            if ($page === null) {
                return;
            }

            foreach ($page as $task) {
                $last = (int) $task->id;
                ++$read;

                try {
                    $moved += $this->move($task, $failures) ? 1 : 0;
                } catch (Throwable) {
                    ++$stay;
                }

                if ($moved === self::BATCH) {
                    break 2;
                }
            }
        } while (\count($page) === self::BATCH && $read < self::READ);

        // After the last row, the next look begins again.
        $stopped = \count($page) === self::BATCH ? $last : 0;

        if ($stopped !== $started) {
            set_config(self::STOPPED_AT, (string) $stopped, $this->component);
        }

        $this->tell($stay);
    }

    private function tell(int $stay): void
    {
        $now = MoodleClock::time();

        if ($stay === 0 || $now - (int) get_config($this->component, self::TOLD_AT) < self::ONE_DAY) {
            return;
        }

        set_config(self::TOLD_AT, (string) $now, $this->component);
        $this->logger->error(sprintf('At least %d adhoc tasks that Moodle gave up could not move into the failures and stay where they are. List the failures, and the log has a line for each one.', $stay));
    }

    /**
     * @return null|array<int, stdClass> null when they could not be read, and the log says it
     */
    private function after(int $id, int $limit): ?array
    {
        global $DB;

        try {
            return $DB->get_records_select('task_adhoc', 'component = :component AND attemptsavailable = 0 AND id > :after', ['component' => $this->component, 'after' => $id], 'id ASC', '*', 0, $limit);
        } catch (Throwable $throwable) {
            $this->logger->error(sprintf('The tasks that Moodle gave up could not be read (%s).', $throwable::class));

            return null;
        }
    }

    /**
     * @return bool false for a task that is not a message, and for one that another process has or took
     *
     * @throws Throwable when the message cannot move
     */
    private function move(stdClass $task, SenderInterface $failures): bool
    {
        global $DB;

        if (!is_a(ltrim((string) $task->classname, '\\'), AbstractMessengerAdhocTask::class, true)) {
            return false;
        }

        // Moodle's own lock of the row: two listings never move it twice.
        $lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $task->id, 0);

        if (!$lock instanceof lock) {
            return false;
        }

        try {
            $task = $DB->get_record('task_adhoc', ['id' => $task->id]);

            if (!$task instanceof stdClass) {
                return false;
            }

            $data = json_decode((string) $task->customdata, true, 512, JSON_THROW_ON_ERROR);
            $envelope = $this->serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);

            // What the task would refuse to run does not become runnable by a retry.
            if (!AdhocUserId::agreesWithOwner(AdhocUserId::ofEnvelope($envelope), $task->userid ?? null)) {
                throw new MessageDecodingFailedException('The task does not run this message.');
            }

            $transport = (string) ($data[MoodleAdhocTransport::TRANSPORT_KEY] ?? '');
            $failures->send($envelope->with(new SentToFailureTransportStamp($transport)));
            $DB->delete_records('task_adhoc', ['id' => $task->id]);
            $this->turns?->ended($envelope, $transport);

            return true;
        } finally {
            $lock->release();
        }
    }
}
