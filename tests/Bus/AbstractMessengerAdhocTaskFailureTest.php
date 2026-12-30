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
use Middag\Moodle\Bus\GivenUpTasks;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use stdClass;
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

    /** Nobody lists or counts the failures here. */
    #[Test]
    public function whatMoodleGaveUpOnIsKeptByTheNextWorkSomeAtATime(): void
    {
        $this->giveUp(range(101, 101 + GivenUpTasks::BATCH));

        $this->dispatch(new QueuedCommand('first'))->execute();

        self::assertSame(['first'], QueuedCommandHandler::$handled);
        self::assertCount(GivenUpTasks::BATCH, $this->db->rows);
        self::assertSame([101 + GivenUpTasks::BATCH], array_keys($this->db->tasks), 'the oldest first');
        $reads = $this->db->givenUpReads;

        // In the same minute the queue is not read again.
        $this->dispatch(new QueuedCommand('second'))->execute();
        self::assertSame($reads, $this->db->givenUpReads);

        $this->aMinuteLater();
        self::assertSame([], $this->db->tasks);
        self::assertCount(GivenUpTasks::BATCH + 1, $this->db->rows);
    }

    /** @param array<string, mixed> $row */
    #[Test]
    #[DataProvider('rowsThatStay')]
    public function aRowThatStaysHoldsNoOtherBack(array $row, bool $isTold): void
    {
        $this->giveUp(range(1, 50), $row);
        $this->giveUp(range(51, 55));
        $this->giveUp(range(56, 105), $row);

        $this->dispatch(new QueuedCommand('first'))->execute();

        self::assertCount(5, $this->db->rows);
        self::assertSame([...range(1, 50), ...range(56, 105)], array_keys($this->db->tasks));

        // One line, with how many, and not again in the same day.
        $this->aMinuteLater();
        $lines = $this->loggedByTheTask('error');
        self::assertCount($isTold ? 1 : 0, $lines);

        if ($isTold) {
            self::assertStringStartsWith('At least 100 adhoc tasks', $lines[0]);
            LiveAdhocQueue::$now += 86_400;
            $this->aMinuteLater();
            self::assertCount(2, $this->loggedByTheTask('error'), 'the next day says it again');
        }
    }

    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function rowsThatStay(): iterable
    {
        yield 'a text that is not JSON' => [['customdata' => '{not json'], true];

        yield 'a body that cannot be read' => [['customdata' => '{"body":"{","headers":"{}","transport":"async"}'], true];

        yield 'a message whose class is gone' => [['customdata' => '{"body":"{}","headers":"{\"type\":\"Gone\"}","transport":"async"}'], true];

        yield 'another task of the plugin' => [['classname' => '\\' . stdClass::class], false];
    }

    #[Test]
    public function theNextLookGoesOnFromWhereTheLastOneStopped(): void
    {
        $stay = range(1, GivenUpTasks::READ + 10);
        $this->giveUp($stay, ['customdata' => '{not json']);
        $this->giveUp([1_000]);

        $this->dispatch(new QueuedCommand('first'))->execute();
        self::assertSame([], $this->db->rows, 'one look does not read them all');

        // Another process of cron, which remembers nothing by itself.
        (new ReflectionProperty(AbstractMessengerAdhocTask::class, 'lookedAt'))->setValue(null, []);
        $this->dispatch(new QueuedCommand('second'))->execute();
        self::assertCount(1, $this->db->rows);

        // And from the first one again after the last.
        $this->giveUp([1]);
        $this->aMinuteLater();
        self::assertCount(2, $this->db->rows);
    }

    #[Test]
    public function whatFailsWhileItLooksNeverRunsTheMessageAgain(): void
    {
        $this->giveUp([101], ['customdata' => '{not json']);
        $GLOBALS['__middag_test_set_config_fails'] = true;

        $this->dispatch(new QueuedCommand('done'))->execute();

        self::assertSame(['done'], QueuedCommandHandler::$handled);
        self::assertStringContainsString('What Moodle gave up on was not kept (RuntimeException)', implode("\n", $this->logged('error')));
    }

    private function aMinuteLater(): void
    {
        LiveAdhocQueue::$now += 60;
        $this->dispatch(new QueuedCommand('later'))->execute();
    }

    /**
     * @param list<int>            $ids
     * @param array<string, mixed> $row what is not as in a good message
     */
    private function giveUp(array $ids, array $row = []): void
    {
        $encoded = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('given up')));

        foreach ($ids as $id) {
            $this->db->tasks[$id] = (object) ($row + [
                'id' => $id,
                'component' => QueueComposition::COMPONENT,
                'classname' => '\\' . QueueTask::class,
                'attemptsavailable' => 0,
                'customdata' => json_encode($encoded + ['transport' => 'async']),
            ]);
        }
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
