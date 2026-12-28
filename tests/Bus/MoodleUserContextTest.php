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

use core\task\adhoc_task;
use core\task\manager as task_manager;
use core\task\scheduled_task;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Exception\LoginAsDispatchException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
final class MoodleUserContextTest extends TestCase
{
    private MoodleUserContext $context;

    protected function setUp(): void
    {
        $this->context = new MoodleUserContext();
    }

    protected function tearDown(): void
    {
        // Clean up global $USER
        unset($GLOBALS['USER']);
    }

    #[Test]
    public function getCurrentUserIdReturnsUserIdWhenSet(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 42];

        $this->assertSame(42, $this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsNullWhenUserNotSet(): void
    {
        unset($GLOBALS['USER']);

        $this->assertNull($this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsNullWhenUserIdIsZero(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];

        $this->assertNull($this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsNullWhenUserHasNoIdProperty(): void
    {
        $GLOBALS['USER'] = (object) [];

        $this->assertNull($this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdCastsStringIdToInt(): void
    {
        $GLOBALS['USER'] = (object) ['id' => '123'];

        $this->assertSame(123, $this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsNullForStringZero(): void
    {
        $GLOBALS['USER'] = (object) ['id' => '0'];

        $this->assertNull($this->context->getCurrentUserId());
    }

    #[Test]
    public function getCurrentUserIdReturnsCorrectIdForLargeValue(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 999999];

        $this->assertSame(999999, $this->context->getCurrentUserId());
    }

    #[Test]
    public function isFinal(): void
    {
        $reflection = new ReflectionClass(MoodleUserContext::class);
        $this->assertTrue($reflection->isFinal());
    }

    #[Test]
    public function duringAnUpgradeNoUserIsNamed(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 42];
        $previous = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['upgraderunning' => time()];

        try {
            self::assertNull($this->context->getCurrentUserId());
        } finally {
            $GLOBALS['CFG'] = $previous;
        }
    }

    #[Test]
    public function insideATaskWithoutAUserNoUserIsNamedNotTheCronUser(): void
    {
        // Cron runs a task without a user as the cron user, the administrator.
        $GLOBALS['USER'] = (object) ['id' => 2];
        $task = new class extends adhoc_task {};

        try {
            task_manager::$runningtask = $task;
            self::assertNull($this->context->getCurrentUserId(), 'an adhoc task without a user');

            task_manager::$runningtask = new scheduled_task();
            self::assertNull($this->context->getCurrentUserId(), 'a scheduled task');
        } finally {
            task_manager::$runningtask = null;
        }
    }

    #[Test]
    public function insideAnAdhocTaskWithAUserThatUserIsNamed(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 9];
        $task = new class extends adhoc_task {};
        $task->set_userid(9);

        try {
            task_manager::$runningtask = $task;
            self::assertSame(9, $this->context->getCurrentUserId());
        } finally {
            task_manager::$runningtask = null;
        }
    }

    #[Test]
    public function theGuestIsNoUser(): void
    {
        $previous = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['siteguest' => 1];
        $GLOBALS['USER'] = (object) ['id' => 1];

        try {
            self::assertNull($this->context->getCurrentUserId());

            $GLOBALS['USER'] = (object) ['id' => 3];
            self::assertSame(3, $this->context->getCurrentUserId(), 'another user is named');
        } finally {
            $GLOBALS['CFG'] = $previous;
        }
    }

    #[Test]
    public function underLoginAsBothNamesAndTheContextAreAnswered(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 42, 'realuser' => 2, 'loginascontext' => (object) ['id' => 9]];

        self::assertSame(42, $this->context->getCurrentUserId());
        self::assertSame(2, $this->context->getImpersonation()?->actorId);
        self::assertSame(['context' => 9], $this->context->getImpersonation()?->limit);
    }

    #[Test]
    public function underLoginAsWithNoContextNothingIsSent(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 42, 'realuser' => 2];

        $this->expectException(LoginAsDispatchException::class);

        $this->context->getImpersonation();
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function inACliScriptNoUserIsNamed(): void
    {
        \define('CLI_SCRIPT', true);
        $GLOBALS['USER'] = (object) ['id' => 2];

        self::assertNull((new MoodleUserContext())->getCurrentUserId());
    }
}
