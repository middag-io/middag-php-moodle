<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Conformance\RecurringTurnConformanceTestCase;
use Middag\Framework\Bus\Contract\RecurringTurnInterface;
use Middag\Framework\Bus\Schedule\RecurrenceKind;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Bus\MoodleRecurringTurn;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * The framework's kit on the stubbed lock factory; the second connection is
 * proved on a real site by the port test of the same name.
 *
 * @internal
 */
#[CoversClass(MoodleRecurringTurn::class)]
final class MoodleRecurringTurnTest extends RecurringTurnConformanceTestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/../stubs/support/output-db.php';

        require_once __DIR__ . '/../stubs/support/msg-file.php';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_locks_held'], $GLOBALS['__middag_test_lock_factory_throws']);
    }

    #[Test]
    public function aLockThatDoesNotAnswerDoesNotStopTheWork(): void
    {
        $GLOBALS['__middag_test_lock_factory_throws'] = true;
        $ran = false;

        $answer = $this->createTurn()->run(new RecurringCommandDeclaration(self::class, 'default', RecurrenceKind::Cron, cron: '0 3 * * *'), static function () use (&$ran): void {
            $ran = true;
        });

        self::assertTrue($answer);
        self::assertTrue($ran);
    }

    #[Test]
    public function theTurnOfACommandWithAScheduledTaskIsTheLockOfThatTask(): void
    {
        $task = new class extends AbstractRecurringCommandTask {
            public static function commandClass(): string
            {
                return MoodleRecurringTurnTest::class;
            }

            public function get_name(): string
            {
                return 'turn';
            }

            protected static function kernelClass(): string
            {
                return PluginAKernel::class;
            }
        };
        $GLOBALS['__middag_test_component_tasks'] = [$task];

        try {
            $resource = (new MoodleRecurringTurn('local_example'))->resource(new RecurringCommandDeclaration(self::class, 'default', RecurrenceKind::Cron, cron: '0 3 * * *'));
        } finally {
            unset($GLOBALS['__middag_test_component_tasks']);
        }

        self::assertSame('\\' . $task::class, $resource);
    }

    protected function createTurn(): RecurringTurnInterface
    {
        return new MoodleRecurringTurn('local_example');
    }

    protected function whileAnotherProcessRuns(RecurringCommandDeclaration $declaration, callable $meanwhile): void
    {
        $GLOBALS['__middag_test_locks_held'] = [(new MoodleRecurringTurn('local_example'))->resource($declaration)];

        try {
            $meanwhile();
        } finally {
            unset($GLOBALS['__middag_test_locks_held']);
        }
    }
}
