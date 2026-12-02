<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain\Task;

use core\task\adhoc_task;
use Middag\Framework\Kernel\Contract\ComponentNameResolverInterface;
use Middag\Moodle\Domain\Task\AdhocService;
use Middag\Moodle\Domain\Task\AdhocTaskDto;
use Middag\Moodle\Support\TaskSupport;
use middag_test_adhoc_task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AdhocService builds adhoc task instances and delegates queue/list operations
 * to TaskSupport. TaskSupport is a final wrapper over core\task\manager, so a
 * real instance is used and delegation is observed through the calls the
 * manager test double records.
 * `middag_test_adhoc_task` (tests/stubs/support/msg-file.php) is a real
 * adhoc_task subclass used as the class-string argument to create().
 *
 * @internal
 */
#[CoversClass(AdhocService::class)]
final class AdhocServiceCoverageTest extends TestCase
{
    private const array GLOBAL_KEYS = [
        '__middag_test_queue_calls',
        '__middag_test_queue_result',
        '__middag_test_rescheduled',
        '__middag_test_adhoc_tasks',
        '__middag_test_adhoc_tasks_calls',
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
    public function testCreateBuildsTheTaskWithCustomDataAndUserid(): void
    {
        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        $task = $service->create('middag_test_adhoc_task', ['foo' => 'bar'], 42);

        self::assertInstanceOf(adhoc_task::class, $task);
        self::assertSame(42, $task->get_userid());
        self::assertEquals((object) ['foo' => 'bar'], $task->get_custom_data());
    }

    #[Test]
    public function testCreateDefaultsToEmptyDataAndNullUserid(): void
    {
        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        $task = $service->create('middag_test_adhoc_task');

        self::assertNull($task->get_userid());
        self::assertSame([], $task->get_custom_data());
    }

    /**
     * Found live: every AsyncCommandTask dispatch triggered Moodle's
     * "Component not set and the class namespace does not match a valid
     * component" debugging() call — nothing ever called set_component() on
     * the queued task. create() now resolves the consuming plugin's own
     * frankenstyle component via ComponentNameResolverInterface (the same
     * mechanism the framework already uses to classify native vs
     * third-party code) and sets it before the task is queued.
     *
     * middag_test_adhoc_task overrides get_component() to return its own
     * fixture property, so this uses a plain adhoc_task subclass that
     * inherits the real (stubbed) set_component()/get_component() pair —
     * see tests/bootstrap.php.
     */
    #[Test]
    public function testCreateSetsTheComponentFromTheResolver(): void
    {
        if (!class_exists('middag_test_plain_adhoc_task', false)) {
            eval('class middag_test_plain_adhoc_task extends \core\task\adhoc_task { public function execute(): void {} public function get_name(): string { return "plain"; } }');
        }

        $service = new AdhocService(new TaskSupport(), $this->componentResolver('local_middag'));

        $task = $service->create('middag_test_plain_adhoc_task');

        self::assertSame('local_middag', $task->get_component());
    }

    #[Test]
    public function testQueueDelegatesToTaskSupportAndReturnsItsResult(): void
    {
        $task = new middag_test_adhoc_task();

        $GLOBALS['__middag_test_queue_result'] = 5;

        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        self::assertTrue($service->queue($task, true));
        self::assertSame([[$task, true]], $GLOBALS['__middag_test_queue_calls']);
    }

    #[Test]
    public function testQueueDefaultsAvoidDuplicatesToFalse(): void
    {
        $task = new middag_test_adhoc_task();

        $GLOBALS['__middag_test_queue_result'] = false;

        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        self::assertFalse($service->queue($task));
        self::assertSame([[$task, false]], $GLOBALS['__middag_test_queue_calls']);
    }

    #[Test]
    public function testRescheduleOrQueueDelegatesToTaskSupport(): void
    {
        $task = new middag_test_adhoc_task();

        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        $service->rescheduleOrQueue($task);

        self::assertSame($task, $GLOBALS['__middag_test_rescheduled']);
    }

    #[Test]
    public function testListDelegatesToTaskSupportAndReturnsTheDtos(): void
    {
        $task = new middag_test_adhoc_task();
        $task->comp = 'core';
        $task->taskid = 1;
        $GLOBALS['__middag_test_adhoc_tasks'] = [$task];

        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        self::assertEquals(
            [new AdhocTaskDto('\middag_test_adhoc_task', 'core', null, 0, '{}', 0, false, 1)],
            $service->list('some_class', true),
        );
        self::assertSame([['some_class', true]], $GLOBALS['__middag_test_adhoc_tasks_calls']);
    }

    #[Test]
    public function testListDefaultsFailedOnlyToFalse(): void
    {
        $service = new AdhocService(new TaskSupport(), $this->componentResolver());

        self::assertSame([], $service->list('some_class'));
        self::assertSame([['some_class', false]], $GLOBALS['__middag_test_adhoc_tasks_calls']);
    }

    private function resetGlobals(): void
    {
        foreach (self::GLOBAL_KEYS as $key) {
            unset($GLOBALS[$key]);
        }
    }

    private function componentResolver(string $component = 'local_test'): ComponentNameResolverInterface
    {
        $resolver = $this->createStub(ComponentNameResolverInterface::class);
        $resolver->method('nativeComponent')->willReturn($component);

        return $resolver;
    }
}
