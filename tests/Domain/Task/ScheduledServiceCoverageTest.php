<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain\Task;

use core\exception\moodle_exception;
use core\task\scheduled_task;
use Middag\Moodle\Domain\Task\ScheduledService;
use Middag\Moodle\Domain\Task\ScheduledTaskDto;
use Middag\Moodle\Support\TaskSupport;
use middag_test_runnow_scheduled_task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ScheduledService centralises scheduled-task business logic, delegating raw
 * lookups to TaskSupport (a real instance over the task manager test double) and applying filtering/overdue logic on
 * ScheduledTaskDto snapshots. runNow() instantiates the class named in the DTO
 * and forwards it to the manager through TaskSupport::runScheduledFromCli(); the
 * `middag_test_runnow_scheduled_task` fixture (tests/stubs/areas/domain2-task.php)
 * is a real scheduled_task subclass satisfying that parameter type.
 *
 * @internal
 */
#[CoversClass(ScheduledService::class)]
final class ScheduledServiceCoverageTest extends TestCase
{
    private const array GLOBAL_KEYS = [
        '__middag_test_scheduled_task',
        '__middag_test_scheduled_task_calls',
        '__middag_test_all_scheduled_tasks',
        '__middag_test_reset_component',
        '__middag_test_next_scheduled',
        '__middag_test_next_scheduled_calls',
        '__middag_test_run_from_cli',
        '__middag_test_run_from_cli_tasks',
    ];

    protected function setUp(): void
    {
        $this->resetGlobals();
    }

    protected function tearDown(): void
    {
        $this->resetGlobals();
    }

    #[Test]
    public function testListDelegatesToTaskSupport(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [$this->task(['component' => 'core'])];

        $result = $this->service()->list();

        self::assertCount(1, $result);
        self::assertSame('\core\task\scheduled_task', $result[0]->classname);
    }

    #[Test]
    public function testGetReturnsTheTaskWhenFound(): void
    {
        $GLOBALS['__middag_test_scheduled_task'] = $this->task(['component' => 'core', 'nextruntime' => 42]);

        $dto = $this->service()->get('\core\task\cron');

        self::assertSame('core', $dto->component);
        self::assertSame(42, $dto->nextruntime);
        self::assertSame(['\core\task\cron'], $GLOBALS['__middag_test_scheduled_task_calls']);
    }

    #[Test]
    public function testGetThrowsWhenTheTaskDoesNotExist(): void
    {
        $this->expectException(moodle_exception::class);

        $this->service()->get('\missing');
    }

    #[Test]
    public function testExistsIsTrueWhenTheTaskIsPresent(): void
    {
        $GLOBALS['__middag_test_scheduled_task'] = $this->task([]);

        self::assertTrue($this->service()->exists('\core\task\cron'));
    }

    #[Test]
    public function testExistsIsFalseWhenTheTaskIsAbsent(): void
    {
        self::assertFalse($this->service()->exists('\missing'));
    }

    #[Test]
    public function testResetComponentDelegatesToTaskSupport(): void
    {
        $this->service()->resetComponent('local_example');

        self::assertSame('local_example', $GLOBALS['__middag_test_reset_component']);
    }

    #[Test]
    public function testListByComponentFiltersOnComponent(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [
            $this->task(['component' => 'core']),
            $this->task(['component' => 'local_example']),
        ];

        $result = $this->service()->listByComponent('local_example');

        self::assertSame([1], array_keys($result));
        self::assertSame('local_example', $result[1]->component);
    }

    #[Test]
    public function testNextDelegatesToTaskSupport(): void
    {
        $GLOBALS['__middag_test_next_scheduled'] = $this->task(['nextruntime' => 600]);

        $dto = $this->service()->next(500);

        self::assertSame(600, $dto->nextruntime);
        self::assertSame([500], $GLOBALS['__middag_test_next_scheduled_calls']);
    }

    #[Test]
    public function testNextReturnsNullWhenNoTaskIsDue(): void
    {
        self::assertNull($this->service()->next(500));
    }

    #[Test]
    public function testIsOverdueIsTrueWhenNextRunTimeIsBeforeNow(): void
    {
        self::assertTrue($this->service()->isOverdue($this->dto(nextruntime: 100), 200));
    }

    #[Test]
    public function testIsOverdueIsFalseWhenNextRunTimeIsAtOrAfterNow(): void
    {
        self::assertFalse($this->service()->isOverdue($this->dto(nextruntime: 300), 200));
    }

    #[Test]
    public function testIsOverdueDefaultsNowToCurrentTime(): void
    {
        // A next run time far in the past is overdue relative to time().
        self::assertTrue($this->service()->isOverdue($this->dto(nextruntime: 1)));
    }

    #[Test]
    public function testIsCustomizedReflectsTheDtoFlag(): void
    {
        $service = $this->service();

        self::assertTrue($service->isCustomized($this->dto(customised: true)));
        self::assertFalse($service->isCustomized($this->dto(customised: false)));
    }

    #[Test]
    public function testRunNowInstantiatesTheTaskAndDelegatesToTaskSupport(): void
    {
        $GLOBALS['__middag_test_scheduled_task'] = new middag_test_runnow_scheduled_task();
        $GLOBALS['__middag_test_run_from_cli'] = true;

        self::assertTrue($this->service()->runNow('\middag_test_runnow_scheduled_task'));
        self::assertCount(1, $GLOBALS['__middag_test_run_from_cli_tasks']);
        self::assertInstanceOf(middag_test_runnow_scheduled_task::class, $GLOBALS['__middag_test_run_from_cli_tasks'][0]);
    }

    #[Test]
    public function testListOverdueFiltersToOverdueTasks(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [
            $this->task(['nextruntime' => 100]),
            $this->task(['nextruntime' => 999]),
        ];

        $result = $this->service()->listOverdue(200);

        self::assertSame([0], array_keys($result));
        self::assertSame(100, $result[0]->nextruntime);
    }

    #[Test]
    public function testListOverdueDefaultsNowToCurrentTime(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [$this->task(['nextruntime' => 1])];

        $result = $this->service()->listOverdue();

        self::assertSame([0], array_keys($result));
    }

    #[Test]
    public function testListDisabledFiltersToDisabledTasks(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [
            $this->task(['disabled' => false]),
            $this->task(['disabled' => true]),
        ];

        $result = $this->service()->listDisabled();

        self::assertSame([1], array_keys($result));
        self::assertTrue($result[1]->disabled);
    }

    #[Test]
    public function testListCustomizedFiltersToCustomisedTasks(): void
    {
        $GLOBALS['__middag_test_all_scheduled_tasks'] = [
            $this->task(['customised' => false]),
            $this->task(['customised' => true]),
        ];

        $result = $this->service()->listCustomized();

        self::assertSame([1], array_keys($result));
        self::assertTrue($result[1]->customised);
    }

    private function service(): ScheduledService
    {
        return new ScheduledService(new TaskSupport(), 'local_example');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function task(array $data): scheduled_task
    {
        $task = new scheduled_task();
        $task->data = $data;

        return $task;
    }

    private function resetGlobals(): void
    {
        foreach (self::GLOBAL_KEYS as $key) {
            unset($GLOBALS[$key]);
        }
    }

    private function dto(
        string $classname = '\core\task\cron',
        string $component = 'core',
        int $nextruntime = 1_000,
        bool $disabled = false,
        bool $customised = false,
    ): ScheduledTaskDto {
        return new ScheduledTaskDto(
            classname: $classname,
            component: $component,
            lastruntime: null,
            nextruntime: $nextruntime,
            disabled: $disabled,
            minute: '*',
            hour: '*',
            day: '*',
            month: '*',
            dayofweek: '*',
            customised: $customised,
            faildelay: 0,
        );
    }
}
