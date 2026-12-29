<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// What a person runs, in a process of its own: the file of a command of the plugin.
// php console.php <folder of the application> <command> [arguments]
//
// CASE_ANSWER is what a person types in a terminal, with the end of the line. Without it there is nobody.

$site = getenv('MIDDAG_MOODLE_ROOT');
$script = (is_dir("{$site}/public") ? "{$site}/public" : $site) . '/local/cases/cli/orders.php';
$answer = getenv('CASE_ANSWER');
$process = proc_open([PHP_BINARY, $script, ...array_slice($argv, 2)], [$answer === false ? ['file', '/dev/null', 'r'] : ['pty'], STDOUT, STDERR], $pipes);

if ($answer !== false) {
    fwrite($pipes[0], $answer);
}

// The terminal stays open until the command ends, as the one of a person.
while (($status = proc_get_status($process))['running']) {
    usleep(10_000);
}

exit($status['exitcode']);
