<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\GivenUpTasks;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Tests\Bus\Fixture\FakeFailureDb;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use stdClass;
use Stringable;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * `send()` stores body, the JSON header map, original transport, time and the
 * time it becomes available, and returns the row id; `get()` and `all()` read
 * only available rows, `get()` the one available first; `ack()`, `reject()`,
 * `all()` and `find()` behave as a listable receiver; an undecodable row is
 * skipped and logged without payload; the table is the one named at construction.
 *
 * @internal
 */
#[CoversClass(MoodleFailureTransport::class)]
#[CoversClass(GivenUpTasks::class)]
final class MoodleFailureTransportTest extends TestCase
{
    private FakeFailureDb $db;

    /** @var list<string> */
    private array $log = [];

    protected function setUp(): void
    {
        LiveAdhocQueue::start();
        LiveAdhocQueue::$now = 1_700_000_000;

        global $DB;
        $DB = new FakeFailureDb();
        $this->db = $DB;
        $this->log = [];
    }

    protected function tearDown(): void
    {
        LiveAdhocQueue::reset();
    }

    #[Test]
    public function aTaskThatCannotBeMovedHoldsNoOtherBack(): void
    {
        $encode = static fn (?int $owner, array $data): stdClass => (object) [
            'component' => 'local_x',
            'classname' => QueueTask::class,
            'attemptsavailable' => 0,
            'userid' => $owner,
            'customdata' => json_encode($data + ['transport' => 'async']),
        ];
        $good = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('good')));
        $stamped = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('other'), [new UserContextStamp(5)]));
        $this->db->tasks = [7 => $encode(null, ['body' => '{', 'headers' => ['type' => 'No']]), 8 => $encode(9, $stamped), 9 => $encode(null, $good)];
        array_walk($this->db->tasks, static fn (stdClass $task, int $id): int => $task->id = $id);

        self::assertCount(1, [...(new MoodleFailureTransport('local_x_failed', logger: new NullLogger(), component: 'local_x'))->all()]);
        self::assertSame([7, 8], array_keys($this->db->tasks));

        $GLOBALS['__middag_test_lock_unavailable'] = true;
        $this->db->tasks[9] = $encode(null, $good);
        $this->db->tasks[9]->id = 9;
        (new MoodleFailureTransport('local_x_failed', logger: new NullLogger(), component: 'local_x'))->getMessageCount();
        unset($GLOBALS['__middag_test_lock_unavailable']);

        self::assertArrayHasKey(9, $this->db->tasks);
    }

    #[Test]
    public function builtOutsideTheKernelWithTheTableAloneItWritesAndReadsARow(): void
    {
        $transport = new MoodleFailureTransport('local_x_failed');

        $sent = $transport->send(new Envelope(new QueuedCommand('outside'), [new SentToFailureTransportStamp('async')]));
        $id = $sent->last(TransportMessageIdStamp::class)?->getId();
        self::assertIsInt($id);

        $found = $transport->find($id);
        self::assertInstanceOf(Envelope::class, $found);
        $message = $found->getMessage();
        self::assertInstanceOf(QueuedCommand::class, $message);
        self::assertSame('outside', $message->value);
        self::assertSame('async', $found->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
        self::assertSame(['local_x_failed'], array_values(array_unique($this->db->tables)));
    }

    #[Test]
    public function aTaskWithNoAttemptLeftMovesIntoTheList(): void
    {
        $encoded = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('given up')));
        $task = static fn (int $id, int $left): stdClass => (object) [
            'id' => $id,
            'component' => 'local_x',
            'classname' => '\\' . QueueTask::class,
            'attemptsavailable' => $left,
            'customdata' => json_encode($encoded + ['transport' => 'async']),
        ];
        $this->db->tasks = [7 => $task(7, 0), 8 => $task(8, 3)];

        $found = [...(new MoodleFailureTransport('local_x_failed', component: 'local_x'))->all()];

        self::assertCount(1, $found);
        self::assertSame('async', $found[0]->last(SentToFailureTransportStamp::class)?->getOriginalReceiverName());
        self::assertSame([8], array_keys($this->db->tasks));
    }

    #[Test]
    public function eachTaskThatStaysHasItsLineWithItsReason(): void
    {
        $encoded = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('of 5'), [new UserContextStamp(5)]));
        $this->db->tasks = [
            7 => $this->givenUp(7, '{not json'),
            8 => $this->givenUp(8, (string) json_encode($encoded + ['transport' => 'async']), 9),
        ];

        iterator_to_array($this->transport('local_x')->all(), false);

        self::assertSame([7, 8], array_keys($this->db->tasks));
        self::assertSame([
            'The adhoc task 7, which Moodle gave up, stays where it is (JsonException).',
            'The adhoc task 8, which Moodle gave up, stays where it is (' . MessageDecodingFailedException::class . ').',
        ], $this->log);
    }

    /**
     * The task opens and the message in it does not: a retry could never run it.
     */
    #[Test]
    public function aTaskWithABodyThatCannotBeReadStaysAndHoldsNoOther(): void
    {
        $encoded = (new CommandSerializer())->encode(new Envelope(new QueuedCommand('good')));
        $this->db->tasks = [
            7 => $this->givenUp(7, (string) json_encode(['body' => 'not json, of Ana', 'transport' => 'async'] + $encoded)),
            8 => $this->givenUp(8, (string) json_encode(['transport' => 'async'])),
            9 => $this->givenUp(9, (string) json_encode($encoded + ['transport' => 'async'])),
        ];

        $listed = iterator_to_array($this->transport('local_x')->all(), false);

        self::assertSame(['good'], array_map($this->valueOf(...), $listed));
        self::assertSame([7, 8], array_keys($this->db->tasks));
        self::assertSame([
            'The adhoc task 7, which Moodle gave up, stays where it is (' . MessageDecodingFailedException::class . ').',
            'The adhoc task 8, which Moodle gave up, stays where it is (' . MessageDecodingFailedException::class . ').',
        ], $this->log, 'the reason, and nothing of the body');
    }

    #[Test]
    public function theListMovesMoreThanTheCronMovesAtATime(): void
    {
        $data = (string) json_encode((new CommandSerializer())->encode(new Envelope(new QueuedCommand('given up'))) + ['transport' => 'async']);

        foreach (range(1, GivenUpTasks::BATCH + 1) as $id) {
            $this->db->tasks[$id] = $this->givenUp($id, $data);
        }

        self::assertCount(GivenUpTasks::BATCH + 1, iterator_to_array($this->transport('local_x')->all(), false));
        self::assertSame([], $this->db->tasks);
    }

    #[Test]
    public function sendStoresTheRow(): void
    {
        $sent = $this->transport()->send(new Envelope(new QueuedCommand('a'), [new SentToFailureTransportStamp('async')]));

        self::assertSame(1, $sent->last(TransportMessageIdStamp::class)?->getId());

        $row = $this->db->rows[1];

        self::assertSame('{"value":"a","mode":"ok"}', $row->body);
        self::assertSame(QueuedCommand::class, json_decode($row->headers, true)['type']);
        self::assertSame('async', $row->transport);
        self::assertSame(1_700_000_000, $row->timecreated, "the time is Moodle's clock");
        self::assertSame(1_700_000_000, $row->availableat, 'a message without a delay is available at once');
        self::assertSame(['local_x_failed'], array_values(array_unique($this->db->tables)), 'the table is the one the consumer named');
    }

    #[Test]
    public function aDelayedMessageIsAvailableWhenItsDelayIsOver(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('later'), [new DelayStamp(90_500)]));

        self::assertSame(1_700_000_091, $this->db->rows[1]->availableat, 'the delay in milliseconds is rounded up to whole seconds');
        self::assertSame([], iterator_to_array($transport->get(), false), 'get() does not yield it before its time');
        self::assertSame([], iterator_to_array($transport->all(), false), 'all() does not list it before its time');
        self::assertSame('later', $this->valueOf($transport->find(1) ?? new Envelope(new stdClass())), 'find() reads it by id at any time, as Doctrine does');

        LiveAdhocQueue::$now = 1_700_000_090;
        self::assertSame([], iterator_to_array($transport->get(), false), 'one second before its time');

        LiveAdhocQueue::$now = 1_700_000_091;
        self::assertSame(['later'], array_map($this->valueOf(...), iterator_to_array($transport->get(), false)));
        self::assertSame(['later'], array_map($this->valueOf(...), iterator_to_array($transport->all(), false)));
    }

    #[Test]
    public function aDelayBelowOneSecondStillWaitsForTheNextSecond(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('soon'), [new DelayStamp(1)]));

        self::assertSame(1_700_000_001, $this->db->rows[1]->availableat);
        self::assertSame([], iterator_to_array($transport->get(), false));
    }

    #[Test]
    public function getYieldsTheRowThatIsAvailableFirst(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('delayed'), [new DelayStamp(5_000)]));
        $transport->send(new Envelope(new QueuedCommand('now')));

        LiveAdhocQueue::$now = 1_700_000_010;

        self::assertSame(['now'], array_map($this->valueOf(...), iterator_to_array($transport->get(), false)), 'get() orders by availability, as Doctrine does');
        self::assertSame(['delayed', 'now'], array_map($this->valueOf(...), iterator_to_array($transport->all(), false)), 'all() lists in id order');
    }

    #[Test]
    public function aTableWithoutTheColumnFailsTheRead(): void
    {
        $this->db->failSelect = true;

        try {
            iterator_to_array($this->transport()->all(), false);
            self::fail('A read the table refuses must throw.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('"local_x_failed"', $transportException->getMessage());
            self::assertStringContainsString('availableat', $transportException->getMessage());
        }
    }

    #[Test]
    public function aFailedInsertThrowsTransportException(): void
    {
        $this->db->failInsert = true;

        $this->expectException(TransportException::class);

        $this->transport()->send(new Envelope(new QueuedCommand('a')));
    }

    #[Test]
    public function getYieldsTheOldestRow(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('first')));
        $transport->send(new Envelope(new QueuedCommand('second')));

        $yielded = iterator_to_array($transport->get(), false);

        self::assertCount(1, $yielded);
        self::assertSame('first', $this->valueOf($yielded[0]));
        self::assertSame(1, $yielded[0]->last(TransportMessageIdStamp::class)?->getId());
        self::assertSame([], iterator_to_array($this->emptyTransport()->get(), false));
    }

    #[Test]
    public function getAckAndRejectDeleteTheRow(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('one')));
        $transport->send(new Envelope(new QueuedCommand('two')));

        $transport->ack(iterator_to_array($transport->get(), false)[0]);
        self::assertSame([2], array_keys($this->db->rows));

        $transport->reject(iterator_to_array($transport->get(), false)[0]);
        self::assertSame([], $this->db->rows);
    }

    #[Test]
    public function ackAndRejectDeleteTheRow(): void
    {
        $transport = $this->transport();
        $sent = $transport->send(new Envelope(new QueuedCommand('x')));
        $transport->ack($sent);

        self::assertSame([], $this->db->rows);

        $sent = $transport->send(new Envelope(new QueuedCommand('y')));
        $transport->reject($sent);

        self::assertSame([], $this->db->rows);
    }

    #[Test]
    public function allAndFindList(): void
    {
        $transport = $this->transport();

        self::assertInstanceOf(ListableReceiverInterface::class, $transport);

        $transport->send(new Envelope(new QueuedCommand('a')));
        $transport->send(new Envelope(new QueuedCommand('b')));
        $transport->send(new Envelope(new QueuedCommand('c')));

        self::assertSame(['a', 'b', 'c'], array_map($this->valueOf(...), iterator_to_array($transport->all(), false)));
        self::assertSame(['a', 'b'], array_map($this->valueOf(...), iterator_to_array($transport->all(2), false)));

        $found = $transport->find(2);

        self::assertInstanceOf(Envelope::class, $found);
        self::assertSame('b', $this->valueOf($found));
        self::assertSame(2, $found->last(TransportMessageIdStamp::class)?->getId());
        self::assertSame('c', $this->valueOf($transport->find('3') ?? new Envelope(new stdClass())));
        self::assertNull($transport->find(99));
        self::assertNull($transport->find('abc'));
    }

    #[Test]
    public function anUndecodableRowIsSkippedAndLogged(): void
    {
        $transport = $this->transport();
        $poison = $this->db->addPoison();
        $transport->send(new Envelope(new QueuedCommand('after')));

        self::assertSame('after', $this->valueOf(iterator_to_array($transport->get(), false)[0]), 'get() skips the poison row');
        self::assertSame(['after'], array_map($this->valueOf(...), iterator_to_array($transport->all(), false)));
        self::assertNull($transport->find($poison));

        self::assertNotSame([], $this->log);

        foreach ($this->log as $line) {
            self::assertStringContainsString('"failed"', $line, 'the line names the transport');
            self::assertStringContainsString((string) $poison, $line, 'and the row id');
            self::assertStringNotContainsString('not json', $line, 'and never the payload');
        }
    }

    #[Test]
    public function aCountTheTableRefusesThrowsATransportException(): void
    {
        $this->db->failSelect = true;

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The failure table "local_x_failed" could not be counted.');

        (new MoodleFailureTransport('local_x_failed'))->getMessageCount();
    }

    #[Test]
    public function theCountIsTheAvailableRows(): void
    {
        $transport = new MoodleFailureTransport('local_x_failed');
        $transport->send(new Envelope(new QueuedCommand('now'), [new SentToFailureTransportStamp('async')]));
        $transport->send(new Envelope(new QueuedCommand('later'), [new SentToFailureTransportStamp('async'), new DelayStamp(60_000)]));

        self::assertSame(1, $transport->getMessageCount(), 'a row that waits for its delay is not counted, as all() does not list it');
    }

    private function givenUp(int $id, string $data, ?int $owner = null): stdClass
    {
        return (object) [
            'id' => $id,
            'component' => 'local_x',
            'classname' => QueueTask::class,
            'attemptsavailable' => 0,
            'userid' => $owner,
            'customdata' => $data,
        ];
    }

    private function transport(?string $component = null): MoodleFailureTransport
    {
        $log = &$this->log;
        $logger = new class($log) extends AbstractLogger {
            /** @param list<string> $log */
            public function __construct(private array &$log) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->log[] = (string) $message;
            }
        };

        return new MoodleFailureTransport('local_x_failed', new CommandSerializer(), $logger, component: $component);
    }

    private function emptyTransport(): MoodleFailureTransport
    {
        global $DB;
        $DB = new FakeFailureDb();

        return new MoodleFailureTransport('local_x_failed');
    }

    private function valueOf(Envelope $envelope): string
    {
        $message = $envelope->getMessage();
        self::assertInstanceOf(QueuedCommand::class, $message);

        return $message->value;
    }
}
