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

use Closure;
use core\lock\lock;
use core\lock\lock_config;
use DateTimeImmutable;
use Generator;
use Middag\Framework\Privacy\Contract\StoredMessagesInterface;
use Middag\Framework\Privacy\StoredMessage;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Middag\Framework\Privacy\StoredMessageState;
use stdClass;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Throwable;

/**
 * The messages of a plugin, for its place of personal data
 * ({@see StoredMessagesPlace}): the ones of `task_adhoc`, that will still run or
 * that Moodle gave up on, and the ones of the failure table of the plugin.
 *
 * The tasks are read first: one that moves into the failures meanwhile is found
 * there, as well as here. Nothing in the failure table says that a message is being repeated, so
 * here no message has the state of one that is.
 *
 * @internal
 */
final readonly class MoodleStoredMessages implements StoredMessagesInterface
{
    /** The rows of one page. */
    private const int PAGE = 100;

    public function __construct(
        private string $table,
        private string $component,
        private SerializerInterface $serializer,
    ) {}

    /**
     * @return Generator<int, StoredMessage>
     */
    public function messages(?string $after = null): Generator
    {
        [$store, $id] = [...explode('-', (string) $after, 2), '0'];

        if ($store !== 'failed') {
            foreach ($this->pages('task_adhoc', 'component = :component AND id > :after', ['component' => $this->component], $store === 'task' ? (int) $id : 0) as $task) {
                if (is_a(ltrim((string) $task->classname, '\\'), AbstractMessengerAdhocTask::class, true)) {
                    yield $this->ofTask($task);
                }
            }
        }

        foreach ($this->pages($this->table, 'id > :after', [], $store === 'failed' ? (int) $id : 0) as $row) {
            yield $this->message('failed-' . $row->id, $row->body, json_decode((string) $row->headers, true), (int) $row->timecreated, StoredMessageState::Failed, fn (): ?bool => $this->remove($this->table, (int) $row->id));
        }
    }

    private function ofTask(stdClass $task): StoredMessage
    {
        $data = json_decode((string) $task->customdata, true);
        $data = is_array($data) ? $data : [];
        $gaveUp = isset($task->attemptsavailable) && (int) $task->attemptsavailable === 0;

        return $this->message(
            'task-' . $task->id,
            $data['body'] ?? null,
            $data['headers'] ?? null,
            (int) (($task->timecreated ?? 0) ?: $task->nextruntime),
            $gaveUp ? StoredMessageState::Failed : StoredMessageState::Queued,
            fn (): ?bool => $this->removeTask((int) $task->id),
        );
    }

    /**
     * @param Closure(): ?bool $remove
     */
    private function message(string $id, mixed $body, mixed $headers, int $since, StoredMessageState $state, Closure $remove): StoredMessage
    {
        try {
            $envelope = $this->serializer->decode(['body' => $body, 'headers' => $headers]);
        } catch (Throwable) {
            $envelope = null;
        }

        return new StoredMessage($id, $envelope, new DateTimeImmutable('@' . $since), $state, $remove);
    }

    /**
     * Under the lock that Moodle and {@see GivenUpTasks} take on the row. Moodle
     * gives a task its attempts back without that lock, when the same one is
     * queued again, so the statement asks for the state too.
     */
    private function removeTask(int $id): ?bool
    {
        $lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $id, 0);

        if (!$lock instanceof lock) {
            return false;
        }

        try {
            return $this->remove('task_adhoc', $id, 'attemptsavailable = 0');
        } finally {
            $lock->release();
        }
    }

    private function remove(string $table, int $id, string $state = '1 = 1'): ?bool
    {
        global $DB;

        // Moodle does not say how many rows a deletion found.
        if (!$DB->record_exists($table, ['id' => $id])) {
            return null;
        }

        $DB->delete_records_select($table, 'id = :id AND ' . $state, ['id' => $id]);

        return $DB->get_record($table, ['id' => $id]) === false;
    }

    /**
     * @param array<string, string> $params
     *
     * @return Generator<int, stdClass>
     */
    private function pages(string $table, string $select, array $params, int $after): Generator
    {
        global $DB;

        do {
            $rows = $DB->get_records_select($table, $select, $params + ['after' => $after], 'id ASC', '*', 0, self::PAGE);

            foreach ($rows as $row) {
                $after = (int) $row->id;

                yield $row;
            }
        } while (count($rows) === self::PAGE);
    }
}
