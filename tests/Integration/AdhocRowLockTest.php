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
use local_fixtureone\task\queue_task;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * One row, one runner: a row a tick claimed is not run by Moodle's cron.
 *
 * @internal
 */
#[CoversNothing]
final class AdhocRowLockTest extends MoodleSiteTestCase
{
    #[Test]
    public function aRowClaimedByATickIsNotRunByCron(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);
        $transport = $this->transport();

        // The tick's claim: get() holds the row until it is acked or released.
        $claimed = iterator_to_array($transport->get(), false);
        self::assertCount(1, $claimed);

        // As under cron, the claimed row records its start, host and process.
        $row = $DB->get_record('task_adhoc', ['classname' => '\\' . queue_task::class, 'userid' => $user->id], '*', MUST_EXIST);
        self::assertNotEmpty($row->timestarted);
        self::assertSame(gethostname(), $row->hostname);
        self::assertSame(getmypid(), (int) $row->pid);

        $cron = self::runCron();
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);

        $transport->releaseUnacked();
        // Released with Moodle's fail delay: make it due now, and cron runs it once.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['classname' => '\\' . queue_task::class, 'userid' => $user->id]);
        $cron = self::runCron();
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    private function queue(int $userId): string
    {
        $marker = 'lock' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp($userId)]);

        return $marker;
    }

    private function transport(): MoodleAdhocTransport
    {
        $transport = FixtureOne::get('messenger.transport.async');
        self::assertInstanceOf(MoodleAdhocTransport::class, $transport);

        return $transport;
    }
}
