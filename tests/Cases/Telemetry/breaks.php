<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

return [
    'the version of the plugin is not in the line' => [
        'by' => ['t04', 't05'],
        ['src/Runtime/MoodleBootstrap.php', "'%' . LogTrace::VERSION_PARAMETER . '%',", 'LogTrace::UNKNOWN,'],
    ],
    'a new version leaves no mark' => [
        'by' => ['t05'],
        ['src/Runtime/Kernel.php', "->warning('version_started');", "->debug('');"],
    ],
    'the command of the detailed log does not read for how long' => [
        'by' => ['t02'],
        ['src/Logging/DebugLogCli.php', 'self::COMMAND, $argv, $output)', 'self::COMMAND, array_slice($argv, 0, 2), $output)'],
    ],
];
