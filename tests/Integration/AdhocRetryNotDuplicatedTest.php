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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * End to end on Moodle's real cron: a handler failure that Symfony retries
 * is delivered again through one new row, and each delivery runs the handler
 * once: two deliveries, two runs, no third, and nothing left in the failure
 * table or the queue.
 *
 * @internal
 */
#[CoversNothing]
final class AdhocRetryNotDuplicatedTest extends MoodleSiteTestCase
{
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
}
