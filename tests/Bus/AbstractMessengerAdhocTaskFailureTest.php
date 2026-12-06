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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * An unrecoverable failure, spent retries and an exception the strategy refuses
 * all end in the failure transport, and the task completes.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[CoversClass(MoodleFailureTransport::class)]
#[RunTestsInSeparateProcesses]
final class AbstractMessengerAdhocTaskFailureTest extends QueueTestCase
{
    #[Test]
    public function anUnrecoverableFailureEndsInTheFailureTransport(): void
    {
        $task = $this->dispatch(new QueuedCommand('doomed', QueuedCommand::UNRECOVERABLE));

        $task->execute();

        $this->assertKeptAsFailed('doomed');
        self::assertSame([(int) $task->get_id()], LiveAdhocQueue::ids(), 'no retry was queued');
    }

    #[Test]
    public function spentRetriesEndInTheFailureTransport(): void
    {
        $task = $this->craft(new Envelope(new QueuedCommand('spent', QueuedCommand::FAIL), [new RedeliveryStamp(2)]));

        $task->execute();

        $this->assertKeptAsFailed('spent');
        self::assertSame([(int) $task->get_id()], LiveAdhocQueue::ids());
    }

    #[Test]
    public function anExceptionTheStrategyRefusesEndsInTheFailureTransport(): void
    {
        QueueComposition::install(retry: ['max_retries' => 0]);

        $task = $this->dispatch(new QueuedCommand('refused', QueuedCommand::FAIL));

        $task->execute();

        $this->assertKeptAsFailed('refused');
    }

    private function assertKeptAsFailed(string $value): void
    {
        self::assertSame([$value], QueuedCommandHandler::$handled);
        self::assertCount(1, $this->db->rows);

        $row = reset($this->db->rows);
        self::assertSame('async', $row->transport, 'the original receiver is kept');

        $stored = (new CommandSerializer())->decode(['body' => $row->body, 'headers' => json_decode($row->headers, true)]);

        self::assertInstanceOf(ErrorDetailsStamp::class, $stored->last(ErrorDetailsStamp::class));
        self::assertSame('async', $stored->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
        self::assertSame([], $this->loggedByTheTask('critical'));
    }
}
