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
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use xmldb_table;

/**
 * End to end on Moodle's real cron: a handler failure that Symfony retries
 * is delivered again through one new row, and each delivery runs the handler
 * once: two deliveries, two runs, no third, and nothing left in the failure
 * table or the queue. A boot failure leaves the row untouched for Moodle's
 * own retry, which its attempts bound, and so does a failure of the plumbing:
 * a failure transport that cannot store the message.
 *
 * @internal
 */
#[CoversNothing]
final class AdhocRetryNotDuplicatedTest extends MoodleSiteTestCase
{
    private const string FAILED = 'local_fixtureone_failed';

    private const string FAILED_AWAY = 'local_fixtureone_failed_away';

    #[Test]
    public function aRetriedFailureRunsOnce(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'failonce' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);

        // The first delivery fails and Symfony queues the retry (no delay).
        $cron = self::runCron();
        $runs = FixtureCommandHandler::runs('local_fixtureone', $marker);

        if (count($runs) === 1) {
            // Cron picked the retry row up on its next run, not this one.
            $cron .= self::runCron();
            $runs = FixtureCommandHandler::runs('local_fixtureone', $marker);
        }

        self::assertSame([(int) $user->id, (int) $user->id], $runs, $cron);
        self::assertSame(0, $DB->count_records('local_fixtureone_failed'), $cron);
        self::assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\local_fixtureone\task\queue_task']), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function aBootFailureIsBoundedByTheAttempts(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'bootfail' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);

        // One attempt left: the boot failure spends it, and Moodle stops there.
        $conditions = ['classname' => '\local_fixtureone\task\queue_task', 'userid' => $user->id];
        $DB->set_field('task_adhoc', 'attemptsavailable', 1, $conditions);
        $flag = FixtureComposition::brokenFlag('local_fixtureone');
        touch($flag);

        try {
            $cron = self::runCron();
        } finally {
            unlink($flag);
        }

        $row = $DB->get_record('task_adhoc', $conditions);
        self::assertNotFalse($row, 'the untouched row is kept for Moodle to retry: ' . $cron);
        self::assertSame(0, (int) $row->attemptsavailable, $cron);
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);

        // With the boot working again and the row due, cron no longer runs it.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, $conditions);
        $cron = self::runCron();
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
    }

    #[Test]
    public function aPlumbingFailureIsBoundedByTheAttempts(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'failalways' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);

        // The failure table is away, so the send to the failure transport,
        // after Symfony's one retry, fails: the plumbing, not the handler.
        $dbman = $DB->get_manager();
        $dbman->rename_table(new xmldb_table(self::FAILED), self::FAILED_AWAY);

        $conditions = ['classname' => '\local_fixtureone\task\queue_task', 'userid' => $user->id];

        try {
            // The first delivery fails and is retried through a new row; the
            // retry fails and cannot reach the failure table.
            $cron = self::runCron();

            if (count(FixtureCommandHandler::runs('local_fixtureone', $marker)) === 1) {
                $cron .= self::runCron();
            }

            self::assertSame([(int) $user->id, (int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);

            // Moodle kept the retry row and spent one of its attempts.
            $row = $DB->get_record('task_adhoc', $conditions);
            self::assertNotFalse($row, $cron);
            self::assertSame(11, (int) $row->attemptsavailable, $cron);

            // The last attempt, due now: spent the same way.
            $DB->set_field('task_adhoc', 'attemptsavailable', 1, $conditions);
            $DB->set_field('task_adhoc', 'nextruntime', time() - 1, $conditions);
            $cron = self::runCron();
            self::assertCount(3, FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
            self::assertSame(0, (int) $DB->get_field('task_adhoc', 'attemptsavailable', $conditions), $cron);
        } finally {
            $dbman->rename_table(new xmldb_table(self::FAILED_AWAY), self::FAILED);
        }

        // With the table back and the row due, Moodle no longer runs it.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, $conditions);
        $cron = self::runCron();
        self::assertCount(3, FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertSame(0, $DB->count_records(self::FAILED), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }
}
