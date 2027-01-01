<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The other side of a deadlock, in a process of its own: it writes more, so the
// server ends the transaction of the test.

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

global $DB;

if ($DB->get_dbfamily() === 'postgres') {
    $DB->execute("SET deadlock_timeout = '30s'");
}

$transaction = $DB->start_delegated_transaction();

for ($more = 0; $more < 30; ++$more) {
    $DB->execute('INSERT INTO {local_cases_lock} (ref) VALUES (?)', ["more-{$more}"]);
}

$DB->execute("UPDATE {local_cases_lock} SET ref = 'two-changed' WHERE ref = 'two'");
echo "ready\n";
$DB->execute("UPDATE {local_cases_lock} SET ref = 'one-changed' WHERE ref = 'one'");
$transaction->allow_commit();
