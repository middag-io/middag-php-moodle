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

use core\task\manager;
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
 * a row cron claimed (through the same manager call cron uses) is not run by
 * a tick.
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
        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);

        // Cron's claim of the row, in another process, with the call cron makes.
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/Probe/claim-adhoc.php', queue_task::class],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        // Bounded: a probe that cannot claim within 30 s fails the test.
        $read = [$pipes[1]];
        $none = [];
        $ready = stream_select($read, $none, $none, 30);
        $claimed = $ready === 1 ? (string) fgets($pipes[1]) : 'no answer within 30 s';
        self::assertStringStartsWith('claimed ', $claimed, $claimed . stream_get_contents($pipes[2]));

        try {
            $factory = FixtureOne::get(WorkerServices::FACTORY_ID);
            self::assertInstanceOf(WorkerFactory::class, $factory);
            $this->transport()->drain($factory, new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));

            self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));
        } finally {
            fclose($pipes[0]);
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
