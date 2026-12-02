<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use core\exception\moodle_exception;
use stdClass;

/**
 * Authentication support wrapper for Moodle's authentication functions.
 *
 * @api
 */
final class AuthSupport
{
    /**
     * Ensures that the user is logged in.
     *
     * @param mixed $courseorid      Course object or ID to check login for
     * @param bool  $autologinguest  Whether to automatically login guest users
     * @param mixed $cm              Course module object or ID
     * @param bool  $setocoinhibit   Whether to store the current URL in $SESSION->wantsurl
     * @param bool  $preventredirect Whether to throw an exception instead of redirecting to the login page
     *
     * @throws moodle_exception if user is not logged in
     */
    public static function requireLogin($courseorid = null, bool $autologinguest = true, $cm = null, bool $setocoinhibit = true, bool $preventredirect = false): void
    {
        require_login($courseorid, $autologinguest, $cm, $setocoinhibit, $preventredirect);
    }

    /**
     * Whether logging in could let the current caller through: true for a
     * caller who is not logged in or is the guest user.
     */
    public static function canLogInToProceed(): bool
    {
        return !isloggedin() || isguestuser();
    }

    /**
     * The URL of the site's login page.
     */
    public static function loginUrl(): string
    {
        return (string) get_login_url();
    }

    /**
     * Checks if the user is currently logged in.
     *
     * @return bool True if logged in, false otherwise
     */
    public static function isLoggedIn(): bool
    {
        return isloggedin();
    }

    /**
     * Checks if the current user is a guest.
     *
     * @return bool True if user is a guest, false otherwise
     */
    public static function isGuest(): bool
    {
        return isguestuser();
    }

    /**
     * Completes the user login process.
     *
     * Moodle's complete_user_login() never returns a falsy value: every
     * return path yields the populated $USER record, and its failure paths
     * redirect (terminating the request) or throw. The previous bool
     * contract made callers write permanently-dead `false` branches.
     *
     * @param stdClass             $user          User object to login
     * @param array<string, mixed> $extrauserinfo extra payload recorded on the
     *                                            \core\event\user_loggedin event
     *
     * @return stdClass the logged-in $USER record
     */
    public static function completeUserLogin(stdClass $user, array $extrauserinfo = []): stdClass
    {
        return complete_user_login($user, $extrauserinfo);
    }

    /**
     * Retrieves the site administrator user record.
     *
     * @return null|stdClass Admin user object or null if not found
     */
    public static function getAdmin(): ?stdClass
    {
        // get_admin() returns stdClass|false (false when $CFG->siteadmins is
        // empty — during install before an admin exists, or transiently in unit
        // tests), never null. Returning that false straight through a ?stdClass
        // signature raises a TypeError in the caller, so normalise it to null.
        $admin = get_admin();

        return $admin instanceof stdClass ? $admin : null;
    }
}
