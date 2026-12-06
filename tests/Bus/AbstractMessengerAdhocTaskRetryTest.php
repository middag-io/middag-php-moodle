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

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * A failure the retry strategy accepts queues a new adhoc task with
 * `DelayStamp` and `RedeliveryStamp`, and the task completes: Moodle's own fail
 * delay never runs, so the message is not delivered twice.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
final class AbstractMessengerAdhocTaskRetryTest extends QueueTestCase
{
    #[Test]
    #[DataProvider('retryable')]
    public function aRetryableFailureQueuesANewTaskAndTheTaskCompletes(string $mode): void
    {
        $original = $this->dispatch(new QueuedCommand('flaky', $mode));

        $original->execute();

        self::assertSame(['flaky'], QueuedCommandHandler::$handled, 'the handler ran once');
        self::assertSame([], $this->db->rows, 'a retry does not reach the failure transport');

        $retries = array_values(array_diff(LiveAdhocQueue::ids(), [(int) $original->get_id()]));
        self::assertCount(1, $retries, 'the retry is a new adhoc task');

        $retry = LiveAdhocQueue::$rows[$retries[0]];
        self::assertInstanceOf(QueueTask::class, $retry);
        $envelope = $this->envelopeOf($retry);

        self::assertSame(1, $envelope->last(RedeliveryStamp::class)?->getRetryCount());
        self::assertSame(1000, $envelope->last(DelayStamp::class)?->getDelay());
        self::assertSame([], LiveAdhocQueue::$failures, 'Moodle was not asked to reschedule the original');
        self::assertSame(1_000_001, LiveAdhocQueue::$rows[$retries[0]]->get_next_run_time(), 'the retry is delayed by the strategy');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function retryable(): iterable
    {
        yield 'a recoverable failure' => [QueuedCommand::RECOVERABLE];

        yield 'a failure the strategy accepts' => [QueuedCommand::FAIL];
    }
}
