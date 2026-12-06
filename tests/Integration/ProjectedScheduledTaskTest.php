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

use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The scheduled task a fixture projects from its command's
 * #[RecurringCommand] through db/tasks.php: Moodle installed it with the
 * attribute's schedule, reads its default again with no kernel built, and
 * lists the tasks of both products on its admin page.
 *
 * @internal
 */
#[CoversNothing]
final class ProjectedScheduledTaskTest extends MoodleSiteTestCase
{
    #[Test]
    public function theInstalledTaskHasTheScheduleOfTheAttribute(): void
    {
        global $DB;

        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            $row = $DB->get_record('task_scheduled', ['classname' => '\\' . $component . '\task\recurring_task']);
            self::assertNotFalse($row, $component);
            self::assertSame(['15', '3', '*', '*', '*'], [$row->minute, $row->hour, $row->day, $row->month, $row->dayofweek]);
            self::assertSame($component, $row->component);
        }
    }

    #[Test]
    public function aDefaultReadOutsideUpgradeBuildsNoKernel(): void
    {
        $output = [];
        $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/Probe/db-files-probe.php') . ' 2>&1', $output, $status);
        self::assertSame(0, $status, implode(PHP_EOL, $output));
        $report = json_decode((string) end($output), true);
        self::assertIsArray($report, implode(PHP_EOL, $output));

        foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
            self::assertSame(1, $report['defaults'][$component]['tasks'] ?? null, $component);
            self::assertSame([], $report['defaults'][$component]['kernels'] ?? null, $component);
        }
    }

    #[Test]
    public function theScheduledTaskPageListsBothProducts(): void
    {
        $page = $this->browserAs(['moodle/site:config'])->get('/admin/tool/task/scheduledtasks.php');

        self::assertSame(200, $page->status, substr($page->body, 0, 500));
        self::assertStringContainsString('local_fixtureone\task\recurring_task', $page->body);
        self::assertStringContainsString('local_fixturetwo\task\recurring_task', $page->body);
    }
}
