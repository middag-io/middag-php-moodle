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
 * runs a row, prints "locked", and holds it until its standard input closes or
 * argv[2] seconds pass. It waits on its input, not in sleep(): a signal ends a
 * sleep() early, and the lock would go with it.
 */

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

$lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . (int) ($argv[1] ?? 0), 5);

if ($lock === false) {
    echo "busy\n";

    exit(1);
}

echo "locked\n";

$deadline = time() + max(1, (int) ($argv[2] ?? 10));

while (time() < $deadline && !feof(STDIN)) {
    $read = [STDIN];
    $none = [];

    if (@stream_select($read, $none, $none, 1) === 1 && fgets(STDIN) === false) {
        break;
    }
}

$lock->release();
