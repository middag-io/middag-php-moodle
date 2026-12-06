<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Security;

use Middag\Moodle\Security\LoginAsScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(LoginAsScope::class)]
final class LoginAsScopeTest extends TestCase
{
    private mixed $prevUser = null;

    protected function setUp(): void
    {
        $this->prevUser = $GLOBALS['USER'] ?? null;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_loginas']);
        $GLOBALS['USER'] = $this->prevUser;
    }

    #[Test]
    public function aLoginAsAtSystemContextIsNotRefused(): void
    {
        self::assertFalse(LoginAsScope::refuses((object) ['contextlevel' => 10]));
    }

    #[Test]
    public function aLoginAsBelowSystemContextIsRefused(): void
    {
        foreach ([40, 50, 70, 30] as $level) {
            self::assertTrue(LoginAsScope::refuses((object) ['contextlevel' => $level]), "level {$level}");
        }
    }

    #[Test]
    public function aLoginAsWithoutAReadableContextIsRefused(): void
    {
        self::assertTrue(LoginAsScope::refuses(null));
        self::assertTrue(LoginAsScope::refuses((object) []));
    }

    #[Test]
    public function aSessionThatIsNotALoginAsIsNotRefused(): void
    {
        $GLOBALS['__middag_test_loginas'] = false;
        $GLOBALS['USER'] = (object) ['id' => 3];

        self::assertFalse(LoginAsScope::refusesCurrentSession());
    }

    #[Test]
    public function theCurrentSessionIsReadFromTheUserRecord(): void
    {
        $GLOBALS['__middag_test_loginas'] = true;
        $GLOBALS['USER'] = (object) ['id' => 3, 'loginascontext' => (object) ['contextlevel' => 50, 'instanceid' => 7]];
        self::assertTrue(LoginAsScope::refusesCurrentSession());

        $GLOBALS['USER'] = (object) ['id' => 3];
        self::assertTrue(LoginAsScope::refusesCurrentSession());

        $GLOBALS['USER'] = (object) ['id' => 3, 'loginascontext' => (object) ['contextlevel' => 10, 'instanceid' => 0]];
        self::assertFalse(LoginAsScope::refusesCurrentSession());
    }

    #[Test]
    public function theReturnUrlIsTheBoundCourseOrTheSiteRoot(): void
    {
        $prevCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://lms.example'];

        try {
            $GLOBALS['USER'] = (object) ['loginascontext' => (object) ['contextlevel' => 50, 'instanceid' => 7]];
            self::assertSame('https://lms.example/course/view.php?id=7', LoginAsScope::returnUrl());

            $GLOBALS['USER'] = (object) ['loginascontext' => (object) ['contextlevel' => 40, 'instanceid' => 2]];
            self::assertSame('https://lms.example/', LoginAsScope::returnUrl());
        } finally {
            $GLOBALS['CFG'] = $prevCfg;
        }
    }
}
