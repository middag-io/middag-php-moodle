<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

use core\session\manager;

/**
 * The kind of Moodle entry the running script is.
 *
 * A session entry runs on Moodle's session cookie. An entry that defines
 * `NO_MOODLE_COOKIES` (a web-service server, `lib/ajax/service-nologin.php`,
 * a token entry of a plugin) has no session cookie, and `WS_SERVER` marks
 * Moodle's own web-service servers, which authenticated the caller already.
 * Moodle reads both constants by truth value (`lib/setup.php`), and so does
 * this class. From Moodle 5.3, a native route declared with `cookies: false`
 * is cookieless through the session manager instead of the constant.
 *
 * @internal
 */
final class MoodleEntry
{
    private function __construct() {}

    /**
     * The entry runs without Moodle's session cookie: the script defines
     * `NO_MOODLE_COOKIES`, or Moodle's session manager says the request takes
     * no cookies and no session is running. From Moodle 5.3, a native route
     * declared with `cookies: false` turns cookies off through the session
     * manager and no longer defines the constant; Moodle 4.5 to 5.2 define
     * it.
     */
    public static function isCookieless(): bool
    {
        return (bool) (get_defined_constants()['NO_MOODLE_COOKIES'] ?? false) || self::sessionManagerTakesNoCookies();
    }

    /** One of Moodle's web-service servers runs the script. */
    public static function isWebServiceServer(): bool
    {
        return (bool) (get_defined_constants()['WS_SERVER'] ?? false);
    }

    /** A session entry: neither cookieless nor a web-service server. */
    public static function hasSession(): bool
    {
        return !self::isCookieless() && !self::isWebServiceServer();
    }

    /**
     * Moodle 5.3's session manager says the request takes no cookies, and no
     * session runs.
     */
    private static function sessionManagerTakesNoCookies(): bool
    {
        if (!class_exists(manager::class) || !method_exists(manager::class, 'supports_cookies') || manager::supports_cookies()) {
            return false;
        }

        // A session that is already running is never cookieless, whatever
        // the flag says afterwards: a token must not land in a live session.
        // Moodle 5.3 ships is_session_active() with supports_cookies(); a
        // manager without it cannot say, and the entry is not cookieless.
        $isActive = [manager::class, 'is_session_active'];

        return \is_callable($isActive) && !$isActive();
    }
}
