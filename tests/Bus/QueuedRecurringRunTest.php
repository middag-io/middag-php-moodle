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

use Closure;
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Schedule\TurnStamp;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Bus\GivenUpTasks;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Tests\Bus\Fixture\HeldCommand;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\MemoryTurnStore;
use Middag\Moodle\Tests\Bus\Fixture\PingTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPing;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPingHandler;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/**
 * A recurring command whose run goes to the queue: the next one does not start
 * while that one waits or runs, and starts when Moodle ended it, by whichever way.
 *
 * @internal
 */
#[CoversClass(AbstractRecurringCommandTask::class)]
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[CoversClass(GivenUpTasks::class)]
#[CoversClass(MoodleAdhocTransport::class)]
#[CoversClass(MoodleFailureTransport::class)]
#[RunTestsInSeparateProcesses]
final class QueuedRecurringRunTest extends QueueTestCase
{
    private const string ID = '0a1b2c3d';

    protected function setUp(): void
    {
        parent::setUp();

        MemoryTurnStore::$turns = [];
        RecurringPingHandler::reset();
        QueueComposition::install(
            extra: static function (ContainerBuilder $builder): void {
                $builder->setAlias('test.async', 'messenger.transport.async')->setPublic(true);
                $builder->setAlias('test.failed', 'messenger.transport.failed')->setPublic(true);
            },
            routing: [RecurringPing::class => ['async'], QueuedCommand::class => ['async']],
        );
    }

    #[Test]
    public function theNextRunWaitsForTheOneInTheQueue(): void
    {
        (new PingTask())->execute();
        (new PingTask())->execute();

        self::assertCount(1, LiveAdhocQueue::ids());
        self::assertStringContainsString('did not run now: the run before is in the queue', implode("\n", $this->logged('warning')));

        LiveAdhocQueue::$rows[1]->execute();
        self::assertSame(1, RecurringPingHandler::$runs);

        (new PingTask())->execute();
        self::assertCount(2, LiveAdhocQueue::ids(), 'the run before ended');
    }

    #[Test]
    public function aRunThatWasNotSentGivesTheTurnBack(): void
    {
        LiveAdhocQueue::$refuse = true;

        try {
            (new PingTask())->execute();
            self::fail('The task must fail.');
        } catch (RuntimeException) {
            self::assertSame([], MemoryTurnStore::$turns);
        }
    }

    #[Test]
    #[DataProvider('refused')]
    public function theTurnEndsWithARowThatIsNotRun(string $case, bool $byCron): void
    {
        $this->turnIsTaken();
        $task = match ($case) {
            'another user' => $this->craft($this->envelope(new QueuedCommand('x'), 7), 8),
            'no user' => $this->craft($this->envelope(new QueuedCommand('x'), 'not-an-id')),
            default => $this->craft($this->envelope(new HeldCommand())),
        };
        $this->db->tasks[(int) $task->get_id()] = (object) ['id' => $task->get_id(), 'firststartingtime' => 100, 'timestarted' => 200, 'component' => 'another', 'attemptsavailable' => 1];

        if ($byCron) {
            $task->execute();
        } else {
            $transport = PluginAKernel::container()->get('test.async');
            self::assertInstanceOf(ReceiverInterface::class, $transport);
            self::assertSame([], [...$transport->get()]);
        }

        self::assertSame([], QueuedCommandHandler::$handled);
        self::assertSame([], MemoryTurnStore::$turns);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function refused(): iterable
    {
        foreach (['another user', 'no user', 'a lost run that waits for a person'] as $case) {
            yield $case . ', by cron' => [$case, true];

            yield $case . ', by a tick' => [$case, false];
        }
    }

    #[Test]
    public function theTurnEndsWithTheLastAttemptOfMoodle(): void
    {
        $this->turnIsTaken();
        $this->failsToHandOver(static fn (QueueTask $task) => $task->set_attempts_available(1));

        self::assertSame([], MemoryTurnStore::$turns);
    }

    #[Test]
    #[DataProvider('whoSees')]
    public function theTurnEndsWhenARunThatMoodleGaveUpIsSeen(bool $byTheNextWork): void
    {
        $this->turnIsTaken();
        $this->db->tasks[900] = (object) [
            'id' => 900,
            'component' => QueueComposition::COMPONENT,
            'classname' => '\\' . QueueTask::class,
            'attemptsavailable' => 0,
            'customdata' => json_encode((new CommandSerializer())->encode($this->envelope(new QueuedCommand('given up'))) + ['transport' => 'async']),
        ];

        if ($byTheNextWork) {
            $this->craft(new Envelope(new QueuedCommand('next')))->execute();
        } else {
            $failures = PluginAKernel::container()->get('test.failed');
            self::assertInstanceOf(MoodleFailureTransport::class, $failures);
            self::assertSame(1, $failures->getMessageCount());
        }

        self::assertCount(1, $this->db->rows);
        self::assertSame([], MemoryTurnStore::$turns);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function whoSees(): iterable
    {
        yield 'by the next work of the queue' => [true];

        yield 'by who counts the failures' => [false];
    }

    #[Test]
    #[DataProvider('delays')]
    public function theTurnGoesOnWhileMoodleRunsItAgain(int $failDelay, int $wait): void
    {
        $this->turnIsTaken();
        $now = time();

        $this->failsToHandOver(static fn (QueueTask $task) => $task->set_fail_delay($failDelay));

        $until = json_decode(MemoryTurnStore::$turns[self::ID] ?? 'null', true)['until'] ?? 0;
        self::assertEqualsWithDelta($now + 86_400 + $wait, $until, 5);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function delays(): iterable
    {
        yield 'the first time' => [0, 60];

        yield 'twice as long each time' => [30_720, 61_440];

        yield 'one day at the most' => [61_440, 86_400];
    }

    /** The row of another queue of the plugin, with the same class of task. */
    #[Test]
    #[DataProvider('users')]
    public function theTurnEndsWithARowOfAnotherTransportThatATickRefuses(int|string|null $user): void
    {
        $this->turnIsTaken('other');
        $this->craft($this->envelope(new QueuedCommand('x'), $user), transport: 'other');

        self::assertSame([], [...$this->tick()->get()]);
        self::assertSame([], MemoryTurnStore::$turns);
    }

    /**
     * @return iterable<string, array{null|int|string}>
     */
    public static function users(): iterable
    {
        yield 'nobody' => [null];

        yield 'an id that is not accepted' => ['not-an-id'];
    }

    #[Test]
    #[DataProvider('attempts')]
    public function aRowThatATickGivesBackTellsTheTurn(int $attempts, bool $ends): void
    {
        $this->turnIsTaken();
        $this->craft($this->envelope(new QueuedCommand('x')))->set_attempts_available($attempts);
        $transport = $this->tick();
        self::assertCount(1, [...$transport->get()]);

        $transport->releaseUnacked();

        $this->assertTurn($ends);
    }

    #[Test]
    #[DataProvider('attempts')]
    public function aRowThatCouldNotBeHeldTellsTheTurn(int $attempts, bool $ends): void
    {
        foreach ([true, false] as $byCron) {
            $this->turnIsTaken();
            $task = $this->craft($this->envelope(new HeldCommand()));
            $task->set_attempts_available($attempts);
            $this->db->tasks[(int) $task->get_id()] = (object) ['id' => $task->get_id(), 'firststartingtime' => 100, 'timestarted' => 200, 'component' => 'another', 'attemptsavailable' => $attempts];
            $this->db->failInsert = true;

            try {
                $byCron ? $task->execute() : [...$this->tick()->get()];
                self::fail('The row must go back to Moodle.');
            } catch (TransportException) {
                $this->assertTurn($ends);
            }

            unset(LiveAdhocQueue::$rows[(int) $task->get_id()]);
        }
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function attempts(): iterable
    {
        yield 'the last attempt' => [1, true];

        yield 'one of many' => [12, false];
    }

    private function tick(): MoodleAdhocTransport
    {
        $transport = PluginAKernel::container()->get('test.async');
        self::assertInstanceOf(MoodleAdhocTransport::class, $transport);

        return $transport;
    }

    private function assertTurn(bool $ended): void
    {
        if ($ended) {
            self::assertSame([], MemoryTurnStore::$turns);

            return;
        }

        $until = json_decode(MemoryTurnStore::$turns[self::ID] ?? 'null', true)['until'] ?? 0;
        self::assertEqualsWithDelta(time() + 86_400 + 60, $until, 5);
    }

    private function turnIsTaken(string $transport = 'async'): void
    {
        MemoryTurnStore::$turns = [self::ID => json_encode(['number' => '0123456789abcdef', 'until' => time() + 60, 'in' => [$transport]], JSON_THROW_ON_ERROR)];
    }

    private function envelope(object $command, int|string|null $user = null): Envelope
    {
        return new Envelope($command, [new TurnStamp(self::ID, '0123456789abcdef'), new UserContextStamp($user)]);
    }

    /**
     * @param Closure(QueueTask): void $before
     */
    private function failsToHandOver(Closure $before): void
    {
        $task = $this->craft($this->envelope(new QueuedCommand('lost', QueuedCommand::RECOVERABLE)));
        $before($task);
        LiveAdhocQueue::$refuse = true;

        try {
            $task->execute();
            self::fail('A failed retry send must be rethrown.');
        } catch (TransportException) {
            // Moodle's own fail delay takes over from here.
        }
    }
}
