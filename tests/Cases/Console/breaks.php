<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Symfony\Component\Console\Application;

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
    'a question with nobody to answer takes its default' => [
        'by' => ['c04'],
        [$runner, '$kernelClass::get(StandaloneConsole::class)', 'new \\' . Application::class . '()'],
    ],
    'the error of a wrong call tells the whole call' => [
        'by' => ['c11'],
        [$runner, 'return $throwable instanceof ExceptionInterface ?', "fwrite(\\STDERR, implode(' ', \$argv));\n\n            return \$throwable instanceof ExceptionInterface ?"],
    ],
    'a person at a terminal is not heard' => [
        'by' => ['c06'],
        [$runner, 'return $application->run(new ArgvInput($argv), $output);', 'return $application->run(new ArgvInput([...$argv, \'--no-interaction\']), $output);'],
    ],
];
