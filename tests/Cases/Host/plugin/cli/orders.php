<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// orders.php <command> [arguments]: the file of a command of the plugin, over the runner that the library uses for its own.

use local_cases\app\Kernel;
use Middag\Moodle\Bus\OneCommandCli;

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

require_once $CFG->libdir . '/clilib.php';

require_once __DIR__ . '/../lib.php';

$classes = ['orders:count' => 'CountOrders', 'orders:erase' => 'EraseOrders', 'orders:send' => 'SendOrders'];
$name = $argv[1] ?? '';

if (!isset($classes[$name])) {
    cli_error("There is no file for \"{$name}\".", 2);
}

exit(OneCommandCli::run('orders.php', Kernel::class, 'Middag\Framework\Tests\Cases\Console\App\src\\' . $classes[$name], [$argv[0], ...array_slice($argv, 2)], null));
