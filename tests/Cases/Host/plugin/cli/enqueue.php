<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// enqueue.php <class> <id> [undo]: a page or a command that asks for work, in the transaction of its fact.

use local_cases\app\Kernel;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

require_once __DIR__ . '/../lib.php';

[, $class, $id] = $argv;
$ports = Kernel::get(Ports::class);

try {
    $ports->connection->transaction(static function () use ($ports, $class, $id, $argv): void {
        $ports->bus->dispatch(new $class($id));

        if (isset($argv[3])) {
            throw new DomainException('The fact is undone.');
        }
    });
} catch (DomainException) {
}
