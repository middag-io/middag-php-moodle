<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixtureone\privacy;

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\userlist;
use local_fixtureone\app\Kernel;
use Middag\Moodle\Privacy\PrivacyProvider;

require_once __DIR__ . '/../../lib.php';

/**
 * The fixture's privacy provider: every request goes to the library's
 * delegate with the product's kernel.
 */
final class provider implements \core_privacy\local\metadata\provider, core_userlist_provider, \core_privacy\local\request\plugin\provider
{
    public static function get_metadata(collection $collection): collection
    {
        return PrivacyProvider::metadata($collection, []);
    }

    public static function get_contexts_for_userid(int $userid): contextlist
    {
        return PrivacyProvider::get_contexts_for_userid(Kernel::class, $userid);
    }

    public static function export_user_data(approved_contextlist $contextlist): void
    {
        PrivacyProvider::export_user_data(Kernel::class, $contextlist);
    }

    public static function delete_data_for_all_users_in_context(context $context): void
    {
        PrivacyProvider::delete_data_for_all_users_in_context(Kernel::class, $context);
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void
    {
        PrivacyProvider::delete_data_for_user(Kernel::class, $contextlist);
    }

    public static function get_users_in_context(userlist $userlist): void
    {
        PrivacyProvider::get_users_in_context(Kernel::class, $userlist);
    }

    public static function delete_data_for_users(approved_userlist $userlist): void
    {
        PrivacyProvider::delete_data_for_users(Kernel::class, $userlist);
    }
}
