<?php

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_fixtureone\app\Kernel;
use Middag\Moodle\Bus\RecurringCommandCli;

// Runs a recurring command of the fixture by hand, as a plugin ships it.

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

exit(RecurringCommandCli::run(Kernel::class, $argv));
