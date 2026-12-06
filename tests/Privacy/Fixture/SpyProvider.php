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
use Middag\Moodle\Privacy\Contract\PrivacyProviderInterface;

/**
 * @internal
 */
final readonly class SpyProvider implements PrivacyProviderInterface
{
    public function __construct(private string $name) {}

    public function addContextsForUserid(int $userid, contextlist $contextlist): void
    {
        PrivacyLog::record($this->name, 'add', (string) $userid);
    }

    public function exportUserData(approved_contextlist $contextlist): void
    {
        PrivacyLog::record($this->name, 'export', spl_object_id($contextlist) . '');
    }

    public function deleteDataForAllUsersInContext(context $context): void
    {
        PrivacyLog::record($this->name, 'deleteAll', spl_object_id($context) . '');
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void
    {
        unset(PrivacyLog::$store[$this->name]);
        PrivacyLog::record($this->name, 'deleteUser', spl_object_id($contextlist) . '');
    }

    public function addUsersInContext(userlist $userlist): void
    {
        PrivacyLog::record($this->name, 'addUsers', spl_object_id($userlist) . '');
    }

    public function deleteDataForUsers(approved_userlist $userlist): void
    {
        PrivacyLog::record($this->name, 'deleteUsers', spl_object_id($userlist) . '');
    }
}
