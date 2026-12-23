<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The adhoc queue is a table of the site's database, so a message sent inside
 * a delegated transaction shares its fate with the fact written there: a
 * rollback leaves no task, and a commit leaves one, which cron runs
 * (MDL-028, item 37).
 *
 * @internal
 */
final class QueuedInsideTransactionTest extends MoodleSiteTestCase
{
    #[Test]
    public function aRollbackLeavesNoAdhocTask(): void
    {
        global $DB;

        $marker = 'rollback' . bin2hex(random_bytes(4));
        $failure = new RuntimeException('the fact is refused');
        $transaction = $DB->start_delegated_transaction();
        $this->dispatch($marker);
        self::assertSame(1, $this->queued($marker), 'the message is in the queue inside the transaction');

        try {
            $transaction->rollback($failure);
            self::fail('Moodle rethrows the failure');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame(0, $this->queued($marker));
    }

    #[Test]
    public function aCommitLeavesTheMessageAndCronRunsIt(): void
    {
        global $DB;

        $marker = 'commit' . bin2hex(random_bytes(4));
        $transaction = $DB->start_delegated_transaction();
        $this->dispatch($marker);
        $transaction->allow_commit();
        self::assertSame(1, $this->queued($marker));

        $cron = self::runCron();

        self::assertCount(1, FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertSame(0, $this->queued($marker), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    private function dispatch(string $marker): void
    {
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp(null)]);
    }

    private function queued(string $marker): int
    {
        global $DB;

        return $DB->count_records_select('task_adhoc', $DB->sql_like('customdata', '?'), ['%' . $marker . '%']);
    }
}
