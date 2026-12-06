<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\lock\lock_config;

/*
 * Run by AdhocRowLockTest under a hard `timeout`: takes the cron lock of the
 * adhoc row argv[1] from Moodle's lock factory, the lock cron holds while it
 * runs a row, prints "locked" and its database backend, holds it for argv[2] seconds, releases it.
 */

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

$lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . (int) ($argv[1] ?? 0), 5);

if ($lock === false) {
    echo "busy\n";

    exit(1);
}

$factory = lock_config::get_lock_factory_class();
$held = $DB->count_records_sql("SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND pid = pg_backend_pid()");
echo 'locked ' . $DB->get_field_sql('SELECT pg_backend_pid()') . ' ' . $factory . ' ' . $held . "\n";
sleep(max(1, (int) ($argv[2] ?? 10)));
$lock->release();
