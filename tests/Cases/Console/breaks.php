<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$runner = 'src/Bus/OneCommandCli.php';

return [
    'a wrong call ends as any failure' => [
        'by' => ['c03'],
        [$runner, 'Command::INVALID : Command::FAILURE', 'Command::FAILURE : Command::FAILURE'],
    ],
    'a failure while it works is told as a wrong call' => [
        'by' => ['c02'],
        [$runner, 'Command::INVALID : Command::FAILURE', 'Command::INVALID : Command::INVALID'],
    ],
    'the error is in the place of the result' => [
        'by' => ['c02'],
        [$runner, '$output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output', '$output'],
    ],
    'a person at a terminal is not heard' => [
        'by' => ['c06'],
        [$runner, 'return $application->run(new ArgvInput($argv), $output);', 'return $application->run(new ArgvInput([...$argv, \'--no-interaction\']), $output);'],
    ],
];
