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
 * Where a "login as" session may go: a session bound to any context below
 * the system (a course, as Moodle's `require_login()` keeps it with
 * `loginasonecourse`, and also a category, a module or a user context, which
 * a third party can create through `core\session\manager::loginas()`) stays
 * inside that context. Only a "login as" at system context is not bound.
 *
 * In the HTTP gate the authenticator always passes the system context, so
 * every framework route counts as outside the bound context and a "login as"
 * below the system reaches no framework route. The branch that accepts a context
 * inside the course is there for a future route-context check.
 *
 * Both contexts are read through Moodle's context fields (`contextlevel`,
 * `path`), so a context record and a `core\context` answer alike.
 *
 * @internal
 */
final class LoginAsScope
{
    /** Moodle's `CONTEXT_SYSTEM`. */
    private const int SYSTEM_LEVEL = 10;

    /**
     * Whether a "login as" session in `$loginAs` is refused on a route whose
     * context is `$route`: true when `$loginAs` is any context but the
     * system one and `$route` is neither that context nor inside it. A
     * context without a path is outside every bound context.
     */
    public static function refuses(?object $loginAs, object $route): bool
    {
        if ($loginAs === null || (int) ($loginAs->contextlevel ?? 0) === self::SYSTEM_LEVEL) {
            return false;
        }

        $bound = (string) ($loginAs->path ?? '');
        $path = (string) ($route->path ?? '');

        if ($bound === '' || $path === '') {
            return true;
        }

        return $path !== $bound && !str_starts_with($path, $bound . '/');
    }
}
