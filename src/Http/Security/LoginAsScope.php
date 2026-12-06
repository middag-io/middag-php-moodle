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
 * Where a "login as" session may go: a session bound to a course stays in
 * that course, as Moodle's `require_login()` keeps it with
 * `loginasonecourse`. A "login as" at system context, or any other level, is
 * not bound by this rule.
 *
 * In the HTTP gate the authenticator always passes the system context, so
 * every framework route counts as outside the course and a course-bound
 * "login as" reaches no framework route. The branch that accepts a context
 * inside the course is there for a future route-context check.
 *
 * Both contexts are read through Moodle's context fields (`contextlevel`,
 * `path`), so a context record and a `core\context` answer alike.
 *
 * @internal
 */
final class LoginAsScope
{
    /** Moodle's `CONTEXT_COURSE`. */
    private const int COURSE_LEVEL = 50;

    /**
     * Whether a "login as" session in `$loginAs` is refused on a route whose
     * context is `$route`: true when `$loginAs` is a course context and
     * `$route` is neither that context nor inside it. A route context without
     * a path is outside every course.
     */
    public static function refuses(?object $loginAs, object $route): bool
    {
        if ($loginAs === null || (int) ($loginAs->contextlevel ?? 0) !== self::COURSE_LEVEL) {
            return false;
        }

        $course = (string) ($loginAs->path ?? '');
        $path = (string) ($route->path ?? '');

        if ($course === '' || $path === '') {
            return true;
        }

        return $path !== $course && !str_starts_with($path, $course . '/');
    }
}
