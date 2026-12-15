<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\check\result;
use core\component as core_component;
use local_fixtureone\app\Kernel;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Runtime\PluginVendorDirectory;

/*
 * The check of the root-mode CI job: boots a Moodle site whose fixture plugin
 * was installed through Composer at the Moodle root, with no vendor/ inside
 * the plugin, and prints the status of the library version check.
 *
 *   php check.php <moodle config.php> [--vendor=served|plugin]
 *
 * --vendor=served (the default) runs the guard over the vendor directory that
 * serves the plugin (PluginVendorDirectory), as the kernel and the status
 * check do, and also boots the plugin's kernel and renders its status check.
 * --vendor=plugin runs the same guard over <plugin>/vendor only, the path the
 * guard used before the root mode was supported: the negative proof.
 *
 * It prints "status: ok", "status: unverifiable" or "status: mismatch" and
 * exits 0 only for ok; any other status, or a failed precondition, exits 1.
 */

$config = $argv[1] ?? '';
$vendor = 'served';

foreach (array_slice($argv, 2) as $option) {
    if (preg_match('/^--vendor=(served|plugin)$/', $option, $match) !== 1) {
        fwrite(STDERR, "Unknown option: {$option}\n");

        exit(1);
    }

    $vendor = $match[1];
}

if ($config === '' || !is_file($config)) {
    fwrite(STDERR, "Usage: php check.php <moodle config.php> [--vendor=served|plugin]\n");

    exit(1);
}

define('CLI_SCRIPT', true);

require $config;

$fail = static function (string $message): never {
    fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);

    exit(1);
};

$component = 'local_fixtureone';
$pluginDir = core_component::get_component_directory($component);

if (!is_string($pluginDir) || !is_dir($pluginDir)) {
    $fail("Moodle does not know {$component}.");
}

echo "plugin directory: {$pluginDir}\n";

if (file_exists($pluginDir . '/vendor')) {
    $fail('The plugin has a vendor/ of its own; the root mode installs none.');
}

$vendorDir = $vendor === 'served' ? PluginVendorDirectory::of($pluginDir) : $pluginDir . '/vendor';
echo "guarded vendor directory ({$vendor}): {$vendorDir}\n";

if ($vendor === 'served') {
    // A fresh notice store: what it holds after the boot comes from the
    // guard the kernel runs while it boots.
    $notice = new MoodleLibraryVersionNotice($component, new ErrorLogLogger());
    $notice->forget(array_keys($notice->stored()));

    try {
        Kernel::container();
    } catch (Throwable $throwable) {
        $fail('The plugin kernel did not boot: ' . $throwable::class . ': ' . $throwable->getMessage());
    }

    echo "kernel: booted\n";

    foreach ($notice->stored() as $record) {
        $fail(sprintf('The guard of the kernel boot reported %s: %s', $record['kind'], (string) ($record['reason'] ?? $record['package'])));
    }

    $report = (new MoodleLibraryVersionCheck(Kernel::class))->get_result();
    echo 'status report: ' . $report->get_status() . ' (' . $report->get_summary() . ")\n";

    if ($report->get_status() !== result::OK) {
        $fail('The status check of the plugin is not OK.');
    }
}

$results = (new LibraryVersionGuard(new ErrorLogLogger(), new MoodleLibraryVersionNotice($component, new ErrorLogLogger())))
    ->check($component, $vendorDir);

$status = 'ok';

foreach ($results as $result) {
    echo '- ' . $result->kind . ': ' . ($result->reason ?? sprintf('%s %s vs %s', $result->package, $result->expected, $result->found)) . "\n";
    $status = $result->isUnverifiable() && $status !== 'mismatch' ? 'unverifiable' : 'mismatch';
}

echo "status: {$status}\n";

exit($status === 'ok' ? 0 : 1);
