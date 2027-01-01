<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Domain\User\UserService;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Who is told about a new account finds its profile fields.
 *
 * @internal
 */
final class CreatedAccountNotifiedTest extends MoodleSiteTestCase
{
    #[Test]
    public function theProfileFieldsAreThereWhenTheOtherPluginsAreTold(): void
    {
        global $CFG, $DB;

        require_once $CFG->dirroot . '/user/lib.php';

        $short = 'told' . bin2hex(random_bytes(4));
        $category = $DB->insert_record('user_info_category', (object) ['name' => $short, 'sortorder' => 99]);
        $field = $DB->insert_record('user_info_field', (object) [
            'shortname' => $short, 'name' => $short, 'datatype' => 'text', 'categoryid' => $category,
            'sortorder' => 1, 'param1' => 30, 'param2' => 2048,
        ]);
        $username = 'notified' . bin2hex(random_bytes(4));
        $id = 0;

        try {
            $id = (new UserService())->createUser((object) [
                'username' => $username,
                'firstname' => 'Told',
                'lastname' => 'Account',
                'email' => $username . '@example.com',
                'profile_field_' . $short => 'blue',
            ], notify: true);

            $seen = $DB->get_field('config_plugins', 'value', ['plugin' => 'local_fixtureone', 'name' => 'created_' . $username]);
            self::assertSame('["blue"]', $seen);
        } finally {
            unset_config('created_' . $username, 'local_fixtureone');

            if ($id > 0) {
                delete_user($DB->get_record('user', ['id' => $id]));
            }

            $DB->delete_records('user_info_field', ['id' => $field]);
            $DB->delete_records('user_info_category', ['id' => $category]);
        }
    }
}
