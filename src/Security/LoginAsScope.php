<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Security;

use core\session\manager;

/**
 * Where a "login as" session may go. A session bound to a context below the
 * system (a course, as Moodle keeps it with `loginasonecourse`, or any other
 * context a third party passes to `core\session\manager::loginas()`) reaches
 * no route of the adapter controllers; Moodle's own pages keep their checks.
 * Only a "login as" at system context is not bound. A session whose bound
 * context cannot be read is refused too.
 *
 * @internal
 */
final class LoginAsScope
{
    /** Moodle's `CONTEXT_SYSTEM`. */
    private const int SYSTEM_LEVEL = 10;

    /** Moodle's `CONTEXT_COURSE`. */
    private const int COURSE_LEVEL = 50;

    /**
     * Whether a "login as" session bound to `$loginAs` is refused: true for
     * any context but the system one, and for a missing context.
     */
    public static function refuses(?object $loginAs): bool
    {
        return $loginAs === null || (int) ($loginAs->contextlevel ?? 0) !== self::SYSTEM_LEVEL;
    }

    /**
     * Whether the current session is a "login as" that the adapter refuses.
     */
    public static function refusesCurrentSession(): bool
    {
        if (!manager::is_loggedinas()) {
            return false;
        }

        return self::refuses(self::boundContext());
    }

    /**
     * Where Moodle sends a course-bound "login as" session: the course page,
     * or the site root for any other bound context.
     */
    public static function returnUrl(): string
    {
        global $CFG;

        $root = (string) ($CFG->wwwroot ?? '');
        $context = self::boundContext();

        if ($context !== null && (int) ($context->contextlevel ?? 0) === self::COURSE_LEVEL && (int) ($context->instanceid ?? 0) > 0) {
            return $root . '/course/view.php?id=' . (int) $context->instanceid;
        }

        return $root . '/';
    }

    private static function boundContext(): ?object
    {
        global $USER;

        $context = $USER->loginascontext ?? null;

        return is_object($context) ? $context : null;
    }
}
