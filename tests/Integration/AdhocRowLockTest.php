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

use core\lock\lock;
use core\lock\lock_config;
use local_fixtureone\app\Kernel as FixtureOne;
use local_fixtureone\task\queue_task;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * One row, one runner: a row a tick claimed is not run by Moodle's cron, and
 * a row whose cron lock another process holds is not run by a tick.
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

        $cron = self::runCron();
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);

        $transport->releaseUnacked();
        // Released with Moodle's fail delay: make it due now, and cron runs it once.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['classname' => '\\' . queue_task::class, 'userid' => $user->id]);
        $cron = self::runCron();
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function aRowClaimedByCronIsNotRunByATick(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);
        $id = (int) $DB->get_field('task_adhoc', 'id', ['classname' => '\\' . queue_task::class, 'userid' => $user->id]);
        self::assertGreaterThan(0, $id);

        // Cron's lock on the row, held by another process for 20 s at most;
        // `timeout` ends that process whatever happens.
        $pipes = [];
        $process = proc_open(
            ['timeout', '30', PHP_BINARY, __DIR__ . '/Probe/hold-adhoc-lock.php', (string) $id, '20'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        try {
            $read = [$pipes[1]];
            $none = [];
            $line = stream_select($read, $none, $none, 15) === 1 ? (string) fgets($pipes[1]) : 'no answer within 15 s';
            self::assertStringStartsWith('locked ', $line, $line . stream_get_contents($pipes[2]));

            // The lock is the one cron and the tick ask for: this process is refused it.
            $mine = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $id, 0);
            $held = json_encode(array_values($DB->get_records_sql("SELECT pid || ':' || objid AS k, granted FROM pg_locks WHERE locktype = 'advisory'")));

            if ($mine instanceof lock) {
                $mine->release();
            }

            self::assertFalse($mine, sprintf('Probe %s; probe status %s; this backend %s; advisory locks %s', trim($line), json_encode(proc_get_status($process)), (string) $DB->get_field_sql('SELECT pg_backend_pid()'), (string) $held));

            $factory = FixtureOne::get(WorkerServices::FACTORY_ID);
            self::assertInstanceOf(WorkerFactory::class, $factory);
            $this->transport()->drain($factory, new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));

            self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), (string) $held);
            self::assertTrue($DB->record_exists('task_adhoc', ['id' => $id]));
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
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
