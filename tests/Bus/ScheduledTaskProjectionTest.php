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

use Middag\Moodle\Bus\ScheduledTaskProjection;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Tests\Bus\Fixture\NightlyReportTask;
use Middag\Moodle\Tests\Bus\Fixture\PingTask;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * The row Moodle reads from `db/tasks.php`: seven keys, the cron fields in
 * order, read from the attribute with no container, and the example file loads
 * with no kernel built, also where Moodle reads a task's default.
 *
 * @internal
 */
#[CoversClass(ScheduledTaskProjection::class)]
#[RunTestsInSeparateProcesses]
final class ScheduledTaskProjectionTest extends KernelTestCase
{
    #[Test]
    public function theRowHasTheSevenKeys(): void
    {
        $row = ScheduledTaskProjection::row(NightlyReportTask::class);

        self::assertSame(
            ['classname', 'blocking', 'minute', 'hour', 'day', 'month', 'dayofweek', 'disabled'],
            array_keys($row),
            'the seven fields Moodle reads, with the class name',
        );
        self::assertSame(NightlyReportTask::class, $row['classname']);
        self::assertSame(0, $row['blocking']);
        self::assertSame(0, $row['disabled']);
    }

    #[Test]
    public function disabledDefaultsToOffAndIsCarriedWhenAsked(): void
    {
        $default = ScheduledTaskProjection::row(NightlyReportTask::class);

        self::assertSame(0, $default['disabled'], 'Moodle default: a task ships switched on');

        $disabled = ScheduledTaskProjection::row(NightlyReportTask::class, disabled: true);

        self::assertSame(1, $disabled['disabled'], 'a task switched off by hand stays off across a build');
    }

    #[Test]
    public function blockingStaysZeroBecauseMoodleIgnoresIt(): void
    {
        // task_scheduled.blocking went away in Moodle 4.4 (MDL-67667). The key
        // keeps the row's long-standing shape; the value is never anything else,
        // so no caller can promise an exclusion the host will not honour.
        foreach ([ScheduledTaskProjection::row(NightlyReportTask::class), ScheduledTaskProjection::row(NightlyReportTask::class, disabled: true)] as $row) {
            self::assertSame(0, $row['blocking']);
        }
    }

    #[Test]
    public function theFlagLeavesTheScheduleAlone(): void
    {
        $plain = ScheduledTaskProjection::row(NightlyReportTask::class);
        $flagged = ScheduledTaskProjection::row(NightlyReportTask::class, disabled: true);

        foreach (['minute', 'hour', 'day', 'month', 'dayofweek'] as $field) {
            self::assertSame($plain[$field], $flagged[$field], sprintf('the flag is not a schedule: %s moved', $field));
        }
    }

    #[Test]
    public function theCronFieldsMapInOrder(): void
    {
        $row = ScheduledTaskProjection::row(RecurringFixture::task("cron: '1 2 3 4 5'"));

        self::assertSame(['1', '2', '3', '4', '5'], [$row['minute'], $row['hour'], $row['day'], $row['month'], $row['dayofweek']]);

        $row = ScheduledTaskProjection::row(NightlyReportTask::class);

        self::assertSame(['30', '2', '*', '*', '1-5'], [$row['minute'], $row['hour'], $row['day'], $row['month'], $row['dayofweek']]);
    }

    #[Test]
    public function theRowNeedsNoContainer(): void
    {
        ScheduledTaskProjection::row(PingTask::class);

        self::assertSame([], FixtureComposition::$builds, 'no kernel was asked to build anything');
    }

    #[Test]
    public function aTaskThatIsNotARecurringTaskIsRefused(): void
    {
        $this->expectException(MoodleConfigurationException::class);

        ScheduledTaskProjection::row(stdClass::class);
    }

    #[Test]
    public function theExampleFileLoads(): void
    {
        $tasks = $this->load();

        self::assertSame([PingTask::class, NightlyReportTask::class], array_column($tasks, 'classname'));
        self::assertSame('*/5', $tasks[0]['minute']);

        foreach ($tasks as $row) {
            self::assertSame(['classname', 'blocking', 'minute', 'hour', 'day', 'month', 'dayofweek', 'disabled'], array_keys($row));
        }
    }

    #[Test]
    public function aDefaultReadOutsideUpgradeBuildsNoKernel(): void
    {
        // Moodle reads the file again for get_default_scheduled_task(), in a request that has no reason to boot a plugin.
        $rows = [];

        foreach ($this->load() as $row) {
            $rows[$row['classname']] = $row;
        }

        self::assertArrayHasKey(NightlyReportTask::class, $rows);
        self::assertSame([], FixtureComposition::$builds);
        self::assertSame([], FixtureComposition::$events);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function load(): array
    {
        $tasks = [];
        $load = static function (string $file) use (&$tasks): void {
            require $file;
        };
        $load(__DIR__ . '/Fixture/db/tasks.php');

        return $tasks;
    }
}
