<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Runtime\Kernel;

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Bootstrap of the integration suite (phpunit.integration.xml): boots the
 * Moodle site at MIDDAG_MOODLE_ROOT as a CLI script, with this checkout's
 * autoloader ahead of Moodle's own, and checks that the two fixture plugins are
 * installed. Every precondition fails the run; nothing is skipped.
 */

$libraryRoot = dirname(__DIR__, 2);
$loader = require $libraryRoot . '/vendor/autoload.php';

$moodleRoot = getenv('MIDDAG_MOODLE_ROOT');

if (!is_string($moodleRoot) || $moodleRoot === '' || !is_file($moodleRoot . '/config.php')) {
    fwrite(STDERR, "MIDDAG_MOODLE_ROOT must name a Moodle dirroot with its config.php.\n");

    exit(1);
}

if (!defined('CLI_SCRIPT')) {
    define('CLI_SCRIPT', true);
}

require $moodleRoot . '/config.php';

// Moodle 5.1+ registers its own Composer autoloader during setup: this
// checkout's classes must win, as the plugin's own vendor/ does on a site.
$loader->unregister();
$loader->register(true);

foreach (['local_fixtureone', 'local_fixturetwo'] as $fixture) {
    $directory = core_component::get_component_directory($fixture);

    if ($directory === null || get_config($fixture, 'version') === false) {
        fwrite(STDERR, sprintf("The fixture plugin %s is not installed in the site at %s.\n", $fixture, $moodleRoot));

        exit(1);
    }
}

foreach ([Kernel::class, GuardedHttpClient::class] as $class) {
    $file = (string) (new ReflectionClass($class))->getFileName();

    if (!str_starts_with($file, $libraryRoot . '/')) {
        fwrite(STDERR, sprintf("%s was loaded from %s, not from this checkout.\n", $class, $file));

        exit(1);
    }
}
