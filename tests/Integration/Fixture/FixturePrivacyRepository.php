<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use RuntimeException;

/**
 * A fixture product's privacy repository: it holds no data, and fails every
 * request while the test's flag file for the component exists.
 */
final readonly class FixturePrivacyRepository implements PrivacyRepositoryInterface
{
    public function __construct(private string $component) {}

    /**
     * The flag that makes the repository of a component fail.
     */
    public static function failureFlag(string $component): string
    {
        global $CFG;

        return $CFG->dataroot . '/temp/' . $component . '_privacy_fails';
    }

    public function addContextsForUserid(int $userid, contextlist $contextlist): void
    {
        $this->failIfFlagged();
    }

    public function exportUserData(approved_contextlist $contextlist): void
    {
        $this->failIfFlagged();
    }

    public function deleteDataForAllUsersInContext(context $context): void
    {
        $this->failIfFlagged();
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void
    {
        $this->failIfFlagged();
    }

    public function addUsersInContext(userlist $userlist): void
    {
        $this->failIfFlagged();
    }

    public function deleteDataForUsers(approved_userlist $userlist): void
    {
        $this->failIfFlagged();
    }

    private function failIfFlagged(): void
    {
        if (is_file(self::failureFlag($this->component))) {
            throw new RuntimeException('The privacy repository of ' . $this->component . ' fails on purpose for an integration test.');
        }
    }
}
