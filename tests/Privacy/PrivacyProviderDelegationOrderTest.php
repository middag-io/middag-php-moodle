<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Privacy;

use context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyComposition;
use Middag\Moodle\Tests\Privacy\Fixture\PrivacyLog;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * Each request method calls the repository first, then every provider in
 * iterator order, with the same arguments.
 *
 * @internal
 */
#[CoversClass(PrivacyProvider::class)]
#[RunTestsInSeparateProcesses]
final class PrivacyProviderDelegationOrderTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PrivacyComposition::install(ProductAKernel::class, 'local_producta', ['a' => 0, 'b' => 0]);
    }

    #[Test]
    public function contextsAreAddedRepositoryFirstThenEachProvider(): void
    {
        $contextlist = PrivacyProvider::get_contexts_for_userid(ProductAKernel::class, 42);

        self::assertSame(['repository:add:42', 'a:add:42', 'b:add:42'], PrivacyLog::$calls);
        self::assertInstanceOf(contextlist::class, $contextlist);
    }

    #[Test]
    public function exportPassesTheSameListToEveryone(): void
    {
        $list = new approved_contextlist();

        PrivacyProvider::export_user_data(ProductAKernel::class, $list);

        $id = (string) spl_object_id($list);
        self::assertSame(['repository:export:' . $id, 'a:export:' . $id, 'b:export:' . $id], PrivacyLog::$calls);
    }

    #[Test]
    public function deleteForAContextPassesTheSameContextToEveryone(): void
    {
        $context = new context();

        PrivacyProvider::delete_data_for_all_users_in_context(ProductAKernel::class, $context);

        $id = (string) spl_object_id($context);
        self::assertSame(['repository:deleteAll:' . $id, 'a:deleteAll:' . $id, 'b:deleteAll:' . $id], PrivacyLog::$calls);
    }

    #[Test]
    public function deleteForAUserPassesTheSameListToEveryone(): void
    {
        $list = new approved_contextlist();

        PrivacyProvider::delete_data_for_user(ProductAKernel::class, $list);

        $id = (string) spl_object_id($list);
        self::assertSame(['repository:deleteUser:' . $id, 'a:deleteUser:' . $id, 'b:deleteUser:' . $id], PrivacyLog::$calls);
    }

    #[Test]
    public function usersInAContextAreAddedRepositoryFirstThenEachProvider(): void
    {
        $list = new userlist();

        PrivacyProvider::get_users_in_context(ProductAKernel::class, $list);

        $id = (string) spl_object_id($list);
        self::assertSame(['repository:addUsers:' . $id, 'a:addUsers:' . $id, 'b:addUsers:' . $id], PrivacyLog::$calls);
    }

    #[Test]
    public function deleteForUsersPassesTheSameListToEveryone(): void
    {
        $list = new approved_userlist();

        PrivacyProvider::delete_data_for_users(ProductAKernel::class, $list);

        $id = (string) spl_object_id($list);
        self::assertSame(['repository:deleteUsers:' . $id, 'a:deleteUsers:' . $id, 'b:deleteUsers:' . $id], PrivacyLog::$calls);
    }
}
