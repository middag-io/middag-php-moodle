<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Moodle\Bus\MoodleRecurringTurnStore;
use Middag\Moodle\Database\MoodleConnectionAdapter;

/*
 * Adds one to the turn "ffffffff", as many times as it is told, with the others
 * that do the same. Prints 1 when it is the one that created it, else 0.
 *
 * Usage: php swap-turns.php <times>
 */

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

global $DB;

$store = new MoodleRecurringTurnStore('local_fixtureone', new MoodleConnectionAdapter($DB, 'local_fixtureone'));
$created = $store->swap('ffffffff', null, '0');
$left = (int) $argv[1];

while ($left > 0) {
    $value = $store->get('ffffffff');

    if ($store->swap('ffffffff', $value, (string) ((int) $value + 1))) {
        --$left;
    }
}

echo $created ? '1' : '0';
