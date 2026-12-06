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

use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Moodle\Bus\ScheduledTaskProjection;
use Middag\Moodle\Tests\Bus\Fixture\NightlyReport;
use Middag\Moodle\Tests\Bus\Fixture\PingTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The catalog and the rows of a plugin agree: a command declared with
 * `#[RecurringCommand]` and absent from `db/tasks.php` never runs on Moodle.
 * This is the test a plugin ships.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class RecurringCatalogMatchesTasksFileTest extends QueueTestCase
{
    #[Test]
    public function theCatalogAndTheRowsAgree(): void
    {
        self::assertSame($this->catalogCommands(), $this->rowCommands(__DIR__ . '/Fixture/db/tasks.php'));
    }

    #[Test]
    public function aCommandWithoutARowIsFound(): void
    {
        $tasks = [];
        $partial = static function () use (&$tasks): void {
            $tasks = [ScheduledTaskProjection::row(PingTask::class)];
        };
        $partial();

        $missing = array_diff($this->catalogCommands(), array_map(static fn (array $row): string => $row['classname']::commandClass(), $tasks));

        self::assertSame([NightlyReport::class], array_values($missing), 'the catalog holds a command that no row runs');
    }

    /**
     * @return list<string>
     */
    private function catalogCommands(): array
    {
        $catalog = ProductAKernel::get(RecurringCommandCatalog::class);
        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);

        $commands = array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all());
        sort($commands);

        return $commands;
    }

    /**
     * @return list<string>
     */
    private function rowCommands(string $file): array
    {
        $tasks = [];
        $load = static function (string $file) use (&$tasks): void {
            require $file;
        };
        $load($file);

        $commands = array_map(static fn (array $row): string => $row['classname']::commandClass(), $tasks);
        sort($commands);

        return $commands;
    }
}
