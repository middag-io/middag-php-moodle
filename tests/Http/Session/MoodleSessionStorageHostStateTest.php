<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use core\session\manager;
use Middag\Moodle\Http\Session\MoodleHostSessionState;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Whether the host session is open is Moodle's answer: the manager's
 * `is_session_active()` on 5.3, `session_status()` on 4.5, and never on a CLI
 * script, a web-service entry or an entry with `NO_MOODLE_COOKIES`, where
 * Moodle opens no session. The constants are process-wide, so each test runs
 * in its own process.
 *
 * @internal
 */
#[CoversClass(MoodleHostSessionState::class)]
#[CoversClass(MoodleSessionStorage::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoodleSessionStorageHostStateTest extends TestCase
{
    #[Test]
    public function onMoodleWithIsSessionActiveTheManagerAnswers(): void
    {
        $storage = new MoodleSessionStorage('local_producta');

        $GLOBALS['__middag_test_session_active'] = true;
        self::assertTrue($storage->hostSessionActive());

        $GLOBALS['__middag_test_session_active'] = false;
        self::assertFalse($storage->hostSessionActive());
    }

    #[Test]
    public function afterWriteCloseTheSessionIsInactive(): void
    {
        $GLOBALS['__middag_test_session_active'] = true;
        $storage = new MoodleSessionStorage('local_producta');

        manager::write_close();

        self::assertFalse($storage->hostSessionActive());
    }

    #[Test]
    public function onMoodleWithoutIsSessionActiveSessionStatusAnswers(): void
    {
        // A 4.5 session manager has no is_session_active(); the PHP session of
        // this CLI process is not active, so neither is the host session.
        $legacy = new class {
            public static function write_close(): void {}
        };

        $storage = new MoodleSessionStorage('local_producta', new MoodleHostSessionState($legacy::class));

        self::assertSame(\PHP_SESSION_ACTIVE === session_status(), $storage->hostSessionActive());
        self::assertFalse($storage->hostSessionActive());
    }

    #[Test]
    public function aCliScriptHasNoSession(): void
    {
        $GLOBALS['__middag_test_session_active'] = true;
        \define('CLI_SCRIPT', true);

        self::assertFalse((new MoodleSessionStorage('local_producta'))->hostSessionActive());
    }

    #[Test]
    public function anEntryWithoutMoodleCookiesHasNoSession(): void
    {
        $GLOBALS['__middag_test_session_active'] = true;
        \define('NO_MOODLE_COOKIES', true);

        self::assertFalse((new MoodleSessionStorage('local_producta'))->hostSessionActive());
    }

    #[Test]
    public function aWebServiceEntryHasNoSession(): void
    {
        $GLOBALS['__middag_test_session_active'] = true;
        \define('WS_SERVER', true);

        self::assertFalse((new MoodleSessionStorage('local_producta'))->hostSessionActive());
    }
}
