<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session\Fixture;

use Middag\Moodle\Http\Session\MoodleHostSessionState;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use stdClass;

/**
 * A Moodle session in the test process: `$_SESSION` with Moodle's `SESSION`
 * and `USER` entries, `$SESSION` and `$USER` bound to them, and the session
 * manager stub open. The previous globals come back after the test.
 *
 * The stub manager answers `is_session_active()` from
 * `$GLOBALS['__middag_test_session_active']`, and `login_user()` writes the
 * regenerated id to `$GLOBALS['__middag_test_session_id']`, which the storage
 * built by {@see self::storage()} reads as `session_id()`.
 *
 * @internal
 */
trait MoodleSessionGlobals
{
    /** @var array<string, mixed> */
    private array $savedSessionGlobals = [];

    protected function openMoodleSession(string $id = 'moodle-sid'): void
    {
        $this->savedSessionGlobals = [
            'session' => $_SESSION ?? null,
            'SESSION' => $GLOBALS['SESSION'] ?? null,
            'USER' => $GLOBALS['USER'] ?? null,
        ];

        $session = new stdClass();
        $user = new stdClass();
        $user->id = 7;
        $user->sesskey = 'sesskey-7';

        $_SESSION = ['SESSION' => $session, 'USER' => $user];
        $GLOBALS['SESSION'] = $session;
        $GLOBALS['USER'] = $user;
        $GLOBALS['__middag_test_session_active'] = true;
        $GLOBALS['__middag_test_session_id'] = $id;
    }

    protected function restoreMoodleSession(): void
    {
        $_SESSION = $this->savedSessionGlobals['session'] ?? [];
        $GLOBALS['SESSION'] = $this->savedSessionGlobals['SESSION'] ?? null;
        $GLOBALS['USER'] = $this->savedSessionGlobals['USER'] ?? null;
        unset($GLOBALS['__middag_test_session_active'], $GLOBALS['__middag_test_session_id']);
    }

    protected static function storage(string $component = 'local_producta'): MoodleSessionStorage
    {
        return new MoodleSessionStorage($component, new MoodleHostSessionState(
            sessionId: static fn (): string => (string) ($GLOBALS['__middag_test_session_id'] ?? ''),
        ));
    }
}
