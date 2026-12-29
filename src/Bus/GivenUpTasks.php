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

use core\lock\lock;
use core\lock\lock_config;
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
    /** How many rows one task of the queue looks at, so its own work does not wait. */
    public const int BATCH = 50;

    public function __construct(
        private string $component,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
    ) {}

    /**
     * A failure here is logged and never hides what the failures already hold.
     *
     * The newest first: a row that stays where it is does not hold the next ones
     * back when there is a limit.
     *
     * @param int $limit how many rows to look at; 0 is all of them
     */
    public function moveInto(SenderInterface $failures, int $limit = 0): void
    {
        global $DB;

        try {
            $tasks = $DB->get_records_select('task_adhoc', 'component = :component AND attemptsavailable = 0', ['component' => $this->component], 'id DESC', '*', 0, $limit);
        } catch (Throwable $throwable) {
            $this->logger->error(sprintf('The tasks that Moodle gave up could not be read (%s).', $throwable::class));

            return;
        }

        ksort($tasks);

        foreach ($tasks as $task) {
            // One row that cannot be moved never holds the others back.
            try {
                $this->move($task, $failures);
            } catch (Throwable $throwable) {
                $this->logger->error(sprintf('The adhoc task %d, which Moodle gave up, stays where it is (%s).', (int) $task->id, $throwable::class));
            }
        }
    }

    private function move(stdClass $task, SenderInterface $failures): void
    {
        global $DB;

        if (!is_a(ltrim((string) $task->classname, '\\'), AbstractMessengerAdhocTask::class, true)) {
            return;
        }

        // Moodle's own lock of the row: two listings never move it twice.
        $lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $task->id, 0);

        if (!$lock instanceof lock) {
            return;
        }

        try {
            $task = $DB->get_record('task_adhoc', ['id' => $task->id]);
            $data = $task instanceof stdClass ? json_decode((string) $task->customdata, true) : null;

            if (!is_array($data)) {
                return;
            }

            $envelope = $this->serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);

            // What the task would refuse to run does not become runnable by a retry.
            if ($envelope->getMessage() instanceof MessageDecodingFailedException
                || !AdhocUserId::agreesWithOwner(AdhocUserId::ofEnvelope($envelope), $task->userid ?? null)) {
                return;
            }

            $failures->send($envelope->with(new SentToFailureTransportStamp((string) ($data[MoodleAdhocTransport::TRANSPORT_KEY] ?? ''))));
            $DB->delete_records('task_adhoc', ['id' => $task->id]);
        } finally {
            $lock->release();
        }
    }
}
