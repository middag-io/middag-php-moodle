<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The other side of a deadlock: a Moodle CLI process that holds row 2 of the
// table given, waits for row 1 and has more to undo, so the server ends the
// transaction of the test. Usage: php deadlock_peer.php <moodle root> <table>

define('CLI_SCRIPT', true);

require $argv[1] . '/config.php';

global $DB;

$table = $argv[2];

if ($DB->get_dbfamily() === 'postgres') {
    // The one that waits this long is ended: the test waits less.
    $DB->execute("SET deadlock_timeout = '30s'");
}

$transaction = $DB->start_delegated_transaction();

for ($id = 10; $id < 40; ++$id) {
    $DB->execute('INSERT INTO {' . $table . '} (id, v) VALUES (?, 9)', [$id]);
}

$DB->execute('UPDATE {' . $table . '} SET v = 9 WHERE id = 2');
echo "ready\n";
$DB->execute('UPDATE {' . $table . '} SET v = 9 WHERE id = 1');
$transaction->allow_commit();
echo "committed\n";
