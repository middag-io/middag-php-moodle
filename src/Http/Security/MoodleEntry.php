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

/**
 * The kind of Moodle entry the running script is.
 *
 * A session entry runs on Moodle's session cookie. An entry that defines
 * `NO_MOODLE_COOKIES` (a web-service server, `lib/ajax/service-nologin.php`,
 * a token entry of a product) has no session cookie, and `WS_SERVER` marks
 * Moodle's own web-service servers, which authenticated the caller already.
 * Moodle reads both constants by truth value (`lib/setup.php`), and so does
 * this class.
 *
 * @internal
 */
final class MoodleEntry
{
    private function __construct() {}

    /** The entry runs without Moodle's session cookie. */
    public static function isCookieless(): bool
    {
        return (bool) (get_defined_constants()['NO_MOODLE_COOKIES'] ?? false);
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
}
