<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace local_fixtureone;

use core\event\user_created;

/**
 * What another plugin finds of an account when it is told about it.
 */
final class observer
{
    public static function user_created(user_created $event): void
    {
        global $DB;

        $userid = (int) $event->objectid;
        $username = (string) $DB->get_field('user', 'username', ['id' => $userid]);

        if (str_starts_with($username, 'notified')) {
            $fields = $DB->get_records_menu('user_info_data', ['userid' => $userid], '', 'id, data');
            set_config('created_' . $username, json_encode(array_values($fields)), 'local_fixtureone');
        }
    }
}
