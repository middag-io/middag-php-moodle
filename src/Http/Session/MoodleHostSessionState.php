<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Session;

use Closure;
use core\session\manager;
use Middag\Moodle\Http\Security\MoodleEntry;

/**
 * What Moodle says about its own session, read at the time of each call.
 *
 * - On a Moodle line whose session manager has `is_session_active()` (5.3),
 *   that answer; on a line without it (4.5), `session_status()`, which agrees
 *   because Moodle's manager is the only code that starts and closes the PHP
 *   session.
 * - Always `false` in a CLI script and on an entry without Moodle's session
 *   cookie (`NO_MOODLE_COOKIES`, a web-service server): Moodle starts no
 *   session there.
 *
 * The id is `session_id()` at the time of the call, never a copy, so an id
 * that `\core\session\manager::login_user()` regenerates is the id reported.
 *
 * @internal
 */
final readonly class MoodleHostSessionState
{
    /**
     * @param class-string           $manager   Moodle's session manager
     * @param null|Closure(): string $sessionId reads the current session id; `session_id()` when null
     */
    public function __construct(
        private string $manager = manager::class,
        private ?Closure $sessionId = null,
    ) {}

    public function active(): bool
    {
        if ((bool) (get_defined_constants()['CLI_SCRIPT'] ?? false) || !MoodleEntry::hasSession()) {
            return false;
        }

        $isActive = [$this->manager, 'is_session_active'];

        if (\is_callable($isActive)) {
            return (bool) $isActive();
        }

        return session_status() === \PHP_SESSION_ACTIVE;
    }

    public function id(): string
    {
        $id = $this->sessionId instanceof Closure ? ($this->sessionId)() : session_id();

        return \is_string($id) ? $id : '';
    }
}
