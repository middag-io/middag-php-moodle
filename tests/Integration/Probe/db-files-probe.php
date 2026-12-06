<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\task\manager;
use Middag\Moodle\Runtime\Kernel;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Run by DbFilesNeverBootTest in a fresh process: boots the Moodle site at
 * MIDDAG_MOODLE_ROOT as a CLI script, loads every db/*.php file of the two
 * fixture plugins, then each plugin's lib.php (the file Moodle includes for
 * callbacks), and prints, as JSON, which kernels exist after each step.
 */

define('CLI_SCRIPT', true);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

$kernels = static function (): array {
    if (!class_exists(Kernel::class, false)) {
        return [];
    }

    $instances = (new ReflectionClass(Kernel::class))->getProperty('instances');

    return array_keys((array) $instances->getValue());
};

$report = ['db' => [], 'defaults' => [], 'lib' => []];

foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
    $directory = (string) core_component::get_component_directory($component);

    foreach (glob($directory . '/db/*.php') ?: [] as $file) {
        // Each file in its own scope, as Moodle's loaders include them.
        (static function (string $file): void {
            global $CFG;
            $capabilities = null;
            $definitions = null;
            $tasks = null;

            require $file;
        })($file);
        $report['db'][$component . '/db/' . basename($file)] = $kernels();
    }
}

// Where Moodle reads a task's default outside an upgrade (the scheduled task
// admin pages): it loads db/tasks.php again.
foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
    $defaults = manager::load_default_scheduled_tasks_for_component($component);
    $report['defaults'][$component] = ['tasks' => count($defaults), 'kernels' => $kernels()];
}

foreach (['local_fixtureone', 'local_fixturetwo'] as $component) {
    require_once core_component::get_component_directory($component) . '/lib.php';
    $report['lib'][$component] = [
        'autoloader' => class_exists(Kernel::class),
        'kernels' => $kernels(),
    ];
}

echo json_encode($report, JSON_THROW_ON_ERROR), PHP_EOL;
