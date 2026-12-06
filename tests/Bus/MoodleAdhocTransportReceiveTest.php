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
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * The receive side: due rows only, through Moodle's task manager and clock;
 * ack and reject delete the row; a poison row is rejected and logged without
 * its payload; a user stamp that differs from the task's user is refused; an
 * unacked row is handed back with the fail delay.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleAdhocTransportReceiveTest extends TransportTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        unset($GLOBALS['__middag_test_adhoc_reset_state'], $GLOBALS['__middag_test_adhoc_started']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_adhoc_reset_state'], $GLOBALS['__middag_test_adhoc_started']);
        parent::tearDown();
    }

    #[Test]
    public function aClaimedRowRecordsItsStartAsCronDoes(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('now')));

        $yielded = iterator_to_array($transport->get(), false);

        self::assertCount(1, $yielded);
        self::assertCount(1, $GLOBALS['__middag_test_adhoc_started'] ?? []);
        self::assertArrayNotHasKey('__middag_test_adhoc_reset_state', $GLOBALS, 'a found row needs no reset');
    }

    #[Test]
    public function getYieldsOnlyDueRows(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('later'), [new DelayStamp(60_000)]));

        self::assertSame([], iterator_to_array($transport->get(), false), 'a row that is not due is not yielded');

        $transport->send(new Envelope(new QueuedCommand('now')));
        $yielded = iterator_to_array($transport->get(), false);

        self::assertCount(1, $yielded);
        $message = $yielded[0]->getMessage();
        self::assertInstanceOf(QueuedCommand::class, $message);
        self::assertSame('now', $message->value);
    }

    #[Test]
    public function getUsesTheMoodleClock(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('later'), [new DelayStamp(60_000)]));

        self::assertSame([], iterator_to_array($transport->get(), false));
        // An empty answer is asked again once, after Moodle's per-process
        // candidate queue is reset; each claim honours the concurrency limits.
        self::assertSame([[1_000_000, true, QueueTask::class], [1_000_000, true, QueueTask::class]], LiveAdhocQueue::$claims, 'the claim carries the clock of Moodle, the limits and the task class');
        self::assertSame(1, $GLOBALS['__middag_test_adhoc_reset_state'] ?? 0);

        LiveAdhocQueue::$now += 60;

        self::assertCount(1, iterator_to_array($transport->get(), false));
        self::assertSame(1_000_060, LiveAdhocQueue::$claims[2][0]);
    }

    #[Test]
    public function ackAndRejectDeleteTheRow(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('a')));
        $transport->send(new Envelope(new QueuedCommand('b')));

        $first = iterator_to_array($transport->get(), false)[0];
        $second = iterator_to_array($transport->get(), false)[0];

        $transport->ack($first);
        self::assertCount(1, LiveAdhocQueue::ids());

        $transport->reject($second);
        self::assertSame([], LiveAdhocQueue::ids());
        self::assertSame([1, 2], LiveAdhocQueue::$completed);
    }

    #[Test]
    public function aPoisonRowIsRejectedAndLogged(): void
    {
        $task = new QueueTask();
        $task->set_custom_data_as_string('{"body":"SECRET-PAYLOAD","headers":{"type":"No\\\Such\\\Command"},"transport":"async"}');

        $id = LiveAdhocQueue::queue($task);

        self::assertSame([], iterator_to_array($this->transport()->get(), false));
        self::assertSame([], LiveAdhocQueue::ids(), 'the transport removed the row itself');
        self::assertCount(1, $this->log);
        self::assertSame('error', $this->log[0]['level']);
        self::assertStringContainsString('"async"', $this->log[0]['message']);
        self::assertStringContainsString((string) $id, $this->log[0]['message']);
        self::assertStringNotContainsString('SECRET-PAYLOAD', $this->log[0]['message']);
    }

    #[Test]
    public function aRowOfAnotherTransportIsRefused(): void
    {
        $task = new QueueTask();
        $task->set_custom_data_as_string((string) json_encode((new CommandSerializer())->encode(new Envelope(new QueuedCommand('x'))) + [MoodleAdhocTransport::TRANSPORT_KEY => 'slow']));
        LiveAdhocQueue::queue($task);

        self::assertSame([], iterator_to_array($this->transport()->get(), false));
        self::assertSame([], LiveAdhocQueue::ids(), 'the refused row is completed, not yielded');
        self::assertCount(1, $this->log);
        self::assertStringContainsString('another transport', $this->log[0]['message']);
    }

    #[Test]
    public function aDifferentUserStampIsRefused(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x'), [new UserContextStamp(5)]));

        $row = LiveAdhocQueue::$rows[1];
        $row->set_userid(6);

        self::assertSame([], iterator_to_array($transport->get(), false));
        self::assertSame([], LiveAdhocQueue::ids(), 'the refused row is completed, not yielded');
        self::assertCount(1, $this->log);
        self::assertStringContainsString('differs', $this->log[0]['message']);
    }

    #[Test]
    public function aMatchingUserStampIsYielded(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x'), [new UserContextStamp('5')]));

        $yielded = iterator_to_array($transport->get(), false);

        self::assertCount(1, $yielded);
        self::assertSame(1, $yielded[0]->last(TransportMessageIdStamp::class)?->getId());
    }

    #[Test]
    public function anUnackedRowIsHandedBack(): void
    {
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x')));

        self::assertCount(1, iterator_to_array($transport->get(), false));
        self::assertSame([], iterator_to_array($transport->get(), false), 'the claimed row is locked');

        $transport->releaseUnacked();

        self::assertSame([1 => 1], LiveAdhocQueue::$failures, 'Moodle was told the row failed');
        self::assertSame(1_000_060, LiveAdhocQueue::$rows[1]->get_next_run_time(), 'the fail delay starts at 60 seconds');
        self::assertSame([], iterator_to_array($transport->get(), false), 'the row is not due before the delay');

        LiveAdhocQueue::$now += 60;

        self::assertCount(1, iterator_to_array($transport->get(), false), 'the row is due again after the delay');

        $transport->releaseUnacked();
        $transport->releaseUnacked();

        self::assertSame([1 => 2], LiveAdhocQueue::$failures, 'a second release hands nothing back twice');
    }

    #[Test]
    public function theTransportHasNoDestructor(): void
    {
        self::assertFalse((new ReflectionClass(MoodleAdhocTransport::class))->hasMethod('__destruct'));
    }
}
