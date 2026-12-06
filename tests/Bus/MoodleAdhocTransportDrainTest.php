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
use core\task\manager;
use LogicException;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\MessageBus;

/**
 * A tick calls `releaseUnacked()` in a `finally`, so a tick that throws hands
 * the row back with the fail delay; a tick outside a CLI script throws.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleAdhocTransportDrainTest extends TransportTestCase
{
    #[Test]
    #[RunInSeparateProcess]
    public function aTickThatThrowsHandsTheRowBackWithTheFailDelay(): void
    {
        \define('CLI_SCRIPT', true);

        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x')));

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(WorkerMessageReceivedEvent::class, static function (): never {
            throw new RuntimeException('the tick failed');
        });

        try {
            $transport->drain(new WorkerFactory($dispatcher, new MessageBus()), new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));
            self::fail('The tick must throw.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('the tick failed', $runtimeException->getMessage());
        }

        self::assertSame([1 => 1], LiveAdhocQueue::$failures);
        self::assertSame([1], LiveAdhocQueue::ids(), 'the row stays in the table');
        self::assertSame(1_000_060, LiveAdhocQueue::$rows[1]->get_next_run_time());
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aTickOutsideCliThrows(): void
    {
        self::assertFalse(\defined('CLI_SCRIPT'));

        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x')));

        try {
            $transport->drain(new WorkerFactory(new EventDispatcher(), new MessageBus()), new WorkerRunOptions(stopWhenIdle: true));
            self::fail('A tick outside a CLI script must throw.');
        } catch (LogicException) {
            self::assertSame([], LiveAdhocQueue::$claims, 'nothing was claimed');
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    public function aTickInsideARunningMoodleTaskThrows(): void
    {
        \define('CLI_SCRIPT', true);
        $transport = $this->transport();
        $transport->send(new Envelope(new QueuedCommand('x')));

        manager::$runningtask = new class extends adhoc_task {
            public function execute(): void {}
        };

        try {
            $transport->drain(new WorkerFactory(new EventDispatcher(), new MessageBus()), new WorkerRunOptions(stopWhenIdle: true));
            self::fail('A tick inside a running Moodle task must throw.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('cannot run inside the Moodle task', $logicException->getMessage());
            self::assertSame([], LiveAdhocQueue::$claims, 'nothing was claimed');
        } finally {
            manager::$runningtask = null;
        }
    }
}
