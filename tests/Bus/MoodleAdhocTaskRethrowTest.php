<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use core\task\adhoc_task;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\TaskFailure;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Messenger\Exception\TransportException;
use Throwable;

/**
 * The retry or the failure send failing propagates: nothing is acked, the task
 * base logs one `critical` line with the message class and the task id, and
 * throws a reference to it, so Moodle's fail delay redelivers the row.
 * Outside that case the task never rethrows.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[CoversClass(TaskFailure::class)]
#[RunTestsInSeparateProcesses]
final class MoodleAdhocTaskRethrowTest extends QueueTestCase
{
    #[Test]
    public function aFailingRetrySendRethrowsAndLogsCriticalOnce(): void
    {
        $task = $this->dispatch(new QueuedCommand('lost', QueuedCommand::RECOVERABLE));
        LiveAdhocQueue::$refuse = true;

        try {
            $task->execute();
            self::fail('A failed retry send must be rethrown.');
        } catch (TransportException) {
            // Moodle's own fail delay takes over from here.
        }

        $this->assertLoggedOnceFor($task);
        self::assertSame([], $this->db->rows);
        self::assertSame([], LiveAdhocQueue::$completed, 'the original row was not deleted');
    }

    #[Test]
    public function aFailingFailureSendRethrowsAndLogsCriticalOnce(): void
    {
        $task = $this->dispatch(new QueuedCommand('lost', QueuedCommand::UNRECOVERABLE));
        $this->db->failInsert = true;

        try {
            $task->execute();
            self::fail('A failed failure send must be rethrown.');
        } catch (TransportException) {
        }

        $this->assertLoggedOnceFor($task);
        self::assertSame([], $this->db->rows);
    }

    /**
     * Moodle writes the text of the exception in the log of the task, and its
     * debug information when debugging is on.
     */
    #[Test]
    public function theHostReceivesAReferenceInPlaceOfTheText(): void
    {
        $task = $this->dispatch(new QueuedCommand('lost', QueuedCommand::RECOVERABLE));
        LiveAdhocQueue::$failure = new class('No answer from https://robot:s3cr3t@queue.example.test') extends RuntimeException {
            public string $debuginfo = 'INSERT INTO task_adhoc: the payload of the message';
        };

        try {
            $task->execute();
            self::fail('A failed retry send must be rethrown.');
        } catch (TransportException $transportException) {
            self::assertMatchesRegularExpression('/^The adhoc task \d+ could not hand its message to a retry or failure transport \(.+\)\. The detail is in the log, under the reference [0-9a-f]{12}\.$/Ds', $transportException->getMessage());
            self::assertStringNotContainsString('example.test', $transportException->getMessage());
            self::assertNotInstanceOf(Throwable::class, $transportException->getPrevious());
        }

        $critical = $this->loggedByTheTask('critical');
        self::assertCount(1, $critical);
        self::assertStringContainsString(substr($transportException->getMessage(), -13, 12), $critical[0]);
        self::assertStringContainsString('@queue.example.test', $critical[0], 'the text is in the log');
        self::assertStringNotContainsString('s3cr3t', $critical[0]);
        self::assertStringNotContainsString('payload', $critical[0]);
    }

    #[Test]
    #[DataProvider('neverRethrown')]
    public function outsideThatCaseTheTaskNeverRethrows(string $mode): void
    {
        $task = $this->dispatch(new QueuedCommand('x', $mode));

        $task->execute();

        self::assertSame([], $this->loggedByTheTask('critical'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function neverRethrown(): iterable
    {
        yield 'handled' => [QueuedCommand::OK];

        yield 'retried' => [QueuedCommand::RECOVERABLE];

        yield 'failed for good' => [QueuedCommand::UNRECOVERABLE];
    }

    private function assertLoggedOnceFor(adhoc_task $task): void
    {
        $critical = $this->loggedByTheTask('critical');

        self::assertCount(1, $critical);
        self::assertStringContainsString(QueuedCommand::class, $critical[0]);
        self::assertStringContainsString('adhoc task ' . $task->get_id(), $critical[0]);
        self::assertStringContainsString(TransportException::class, $critical[0]);
    }
}
