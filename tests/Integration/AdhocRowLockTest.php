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

    #[Test]
    public function aRowClaimedByCronIsNotRunByATick(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);
        $id = (int) $DB->get_field('task_adhoc', 'id', ['classname' => '\\' . queue_task::class, 'userid' => $user->id]);
        self::assertGreaterThan(0, $id);

        // Cron's lock on the row, held by another process until this test
        // writes the release file; the holder and `timeout` both end it in 90 s.
        $base = sys_get_temp_dir() . '/it-hold-' . bin2hex(random_bytes(4));
        [$ready, $release] = [$base . '.ready', $base . '.release'];
        $pipes = [];
        $process = proc_open(
            ['timeout', '120', PHP_BINARY, __DIR__ . '/Probe/hold-adhoc-lock.php', (string) $id, $ready, $release, '90'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        try {
            for ($wait = 0; $wait < 300 && !is_file($ready) && proc_get_status($process)['running']; ++$wait) {
                usleep(100000);
                clearstatcache();
            }

            self::assertFileExists($ready, 'the holder never took the lock: ' . json_encode(proc_get_status($process)));
            self::assertTrue(proc_get_status($process)['running'], 'the holder ended before the tick');

            // The lock is the one cron and the tick ask for: this process is refused it.
            $mine = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . $id, 0);

            if ($mine instanceof lock) {
                $mine->release();
            }

            self::assertFalse($mine);

            $factory = FixtureOne::get(WorkerServices::FACTORY_ID);
            self::assertInstanceOf(WorkerFactory::class, $factory);
            $this->transport()->drain($factory, new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));

            self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));
            self::assertTrue($DB->record_exists('task_adhoc', ['id' => $id]));
            self::assertTrue(proc_get_status($process)['running'], 'the holder ended during the tick');
        } finally {
            touch($release);
            fclose($pipes[0]);
            $errors = (string) stream_get_contents($pipes[2]);
            $status = proc_close($process);
            @unlink($ready);
            @unlink($release);
        }

        self::assertSame(0, $status, $errors);

        // Released by its holder, the row runs once under cron.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['id' => $id]);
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
