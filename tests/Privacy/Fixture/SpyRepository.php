<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy\Fixture;

use context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;

/**
 * @internal
 */
final class SpyRepository implements PrivacyRepositoryInterface
{
    public function addContextsForUserid(int $userid, contextlist $contextlist): void
    {
        PrivacyLog::record('repository', 'add', (string) $userid);
    }

    public function exportUserData(approved_contextlist $contextlist): void
    {
        PrivacyLog::record('repository', 'export', spl_object_id($contextlist) . '');
    }

    public function deleteDataForAllUsersInContext(context $context): void
    {
        PrivacyLog::record('repository', 'deleteAll', spl_object_id($context) . '');
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void
    {
        unset(PrivacyLog::$store['repository']);
        PrivacyLog::record('repository', 'deleteUser', spl_object_id($contextlist) . '');
    }

    public function addUsersInContext(userlist $userlist): void
    {
        PrivacyLog::record('repository', 'addUsers', spl_object_id($userlist) . '');
    }

    public function deleteDataForUsers(approved_userlist $userlist): void
    {
        PrivacyLog::record('repository', 'deleteUsers', spl_object_id($userlist) . '');
    }
}
