<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use core\session\manager;
use core\task\adhoc_task;
use core\task\manager as task_manager;
use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Moodle\Exception\LoginAsDispatchException;

/**
 * The Moodle user a dispatched message runs as (MDL-027, item 5b).
 *
 * It names a user only when one is acting, never the site's system work, so
 * no message runs with the administrator's privilege by default:
 *  - during an upgrade (`$CFG->upgraderunning`), it returns null;
 *  - inside a running task, it returns the user of an adhoc task that has
 *    one, and null otherwise: cron runs a task without a user as the cron
 *    user, which is the administrator;
 *  - in any other CLI script, it returns null; a script that acts for a user
 *    stamps that user itself;
 *  - while an administrator is logged in as another user, it returns the id of
 *    that other user, and {@see self::getImpersonation()} names the
 *    administrator and the context of the entry, so the work keeps both names
 *    and the limit;
 *  - otherwise it returns the id of `$USER`, or null for the empty user (id 0)
 *    and for the guest account (`$CFG->siteguest`).
 *
 * Public surface: the consumer's composition root registers this concrete for
 * the framework `UserContextResolverInterface` — the adapter ships no container
 * builder by design, so whoever boots the kernel names the class.
 *
 * @api
 */
final class MoodleUserContext implements UserContextResolverInterface
{
    public function getCurrentUserId(): ?int
    {
        global $CFG, $USER;

        if (!empty($CFG->upgraderunning)) {
            return null;
        }

        $task = task_manager::$runningtask;

        if ($task !== null) {
            $owner = $task instanceof adhoc_task ? $task->get_userid() : null;

            return $owner !== null && (int) $owner > 0 ? (int) $owner : null;
        }

        if (CliGuard::isCli()) {
            return null;
        }

        if (!isset($USER->id) || (int) $USER->id === 0) {
            return null;
        }

        // The guest account is no one: its work would be refused on receipt
        // and end in the failure table on every visit.
        if (isset($CFG->siteguest) && (int) $USER->id === (int) $CFG->siteguest) {
            return null;
        }

        return (int) $USER->id;
    }

    /**
     * {@inheritDoc}
     *
     * The limit of a Moodle login-as is its context, a course or the site:
     * `['context' => id]`.
     *
     * @throws LoginAsDispatchException when the login-as has no context to limit the work to
     */
    public function getImpersonation(): ?Impersonation
    {
        global $CFG, $USER;

        if (!empty($CFG->upgraderunning) || task_manager::$runningtask !== null || CliGuard::isCli() || !manager::is_loggedinas()) {
            return null;
        }

        $context = $USER->loginascontext ?? null;

        if (!isset($context->id)) {
            throw new LoginAsDispatchException('The limit of this login-as cannot be read, so no work is sent from it.');
        }

        return new Impersonation((int) $USER->realuser, ['context' => (int) $context->id]);
    }
}
