<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Composer\Autoload\ClassLoader;
use core\cron;
use Middag\Framework\Tests\Cases\Applications;
use Middag\Framework\Tests\Cases\RunningApplication;
use Middag\Moodle\Tests\Cases\Host\FrameworkCases;
use Middag\Moodle\Tests\Cases\Host\PluginApplication;
use Sentry\SentrySdk;

// The tests are a command line script of the site of MIDDAG_MOODLE_ROOT.

$library = dirname(__DIR__, 3);
$moodle = getenv('MIDDAG_MOODLE_ROOT');

if (!is_string($moodle) || !is_file("{$moodle}/config.php") || !is_file("{$library}/vendor/middag-io/framework/tests/Cases/bootstrap.php")) {
    fwrite(STDERR, "The cases need a site and the source of middag-io/framework: tests/Cases/README.md says how.\n");

    exit(1);
}

// The pages and the processes of the site read the library by this link.
if (realpath((is_dir("{$moodle}/public") ? "{$moodle}/public" : $moodle) . '/local/cases/vendor') !== realpath("{$library}/vendor")) {
    fwrite(STDERR, "The plugin of the cases reads another copy of the library: test:cases:break is running, or it was stopped in the middle.\n");

    exit(1);
}

/** @var ClassLoader $loader */
$loader = require "{$library}/vendor/autoload.php";

if (!class_exists(SentrySdk::class)) {
    fwrite(STDERR, "The cases need sentry/sentry: tests/Cases/README.md says how.\n");

    exit(1);
}

define('CLI_SCRIPT', true);

require "{$moodle}/config.php";

// Moodle 5.1+ registers its own Composer autoloader: the one of the plugin goes first, as in a site.
$loader->unregister();
$loader->register(true);

// The functions of PHP that the cases replace.
require FrameworkCases::folder() . '/bootstrap.php';

cron::setup_user(get_admin());

Applications::$host = static fn (string $folder, array $options): RunningApplication => new PluginApplication($folder, $options);
