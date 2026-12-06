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
 * Run by AdhocRowLockTest: takes the cron lock of the adhoc row argv[1] from
 * Moodle's lock factory (the lock cron holds while it runs a row), writes the
 * ready file argv[2], and holds the lock until the release file argv[3]
 * exists or argv[4] seconds pass. It polls the file and the clock, so a signal
 * that ends one wait early does not end the hold. Exit 0 after a release on
 * the file, 3 on the deadline, 1 when the lock was busy.
 *
 * Usage: php hold-adhoc-lock.php <row id> <ready file> <release file> <seconds>
 */

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

[, $id, $ready, $release, $seconds] = $argv + [null, '0', '', '', '30'];
$lock = lock_config::get_lock_factory('cron')->get_lock('adhoc_' . (int) $id, 5);

if ($lock === false) {
    fwrite(STDERR, "busy\n");

    exit(1);
}

file_put_contents($ready, (string) getmypid());
$deadline = microtime(true) + max(1, (int) $seconds);

while (!is_file($release) && microtime(true) < $deadline) {
    usleep(50000);
    clearstatcache();
}

$released = is_file($release);
$lock->release();
fwrite(STDERR, $released ? "released on the file\n" : "released on the deadline\n");

exit($released ? 0 : 3);
