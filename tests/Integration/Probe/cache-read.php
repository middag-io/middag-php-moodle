<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// Another process of the site reads entries of a plugin's cache, and says them as JSON.
//   php cache-read.php <key>...

use Middag\Moodle\Cache\MoodleMucAdapter;
use Psr\Log\NullLogger;

define('CLI_SCRIPT', true);

require dirname(__DIR__, 3) . '/vendor/autoload.php';

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

$pool = new MoodleMucAdapter('local_fixtureone', 'app');
$pool->setLogger(new NullLogger());
$values = [];

foreach (array_slice($argv, 1) as $key) {
    $values[] = $pool->getItem($key)->get();
}

echo json_encode($values, JSON_THROW_ON_ERROR);
