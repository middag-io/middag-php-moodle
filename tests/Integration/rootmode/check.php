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
use local_fixtureone\app\Kernel as KernelOne;
use local_fixtureone\app\PluginFacade as FacadeOne;
use local_fixtureone\app\PluginHookFacade as HookFacadeOne;
use local_fixturetwo\app\Kernel as KernelTwo;
use local_fixturetwo\app\PluginFacade as FacadeTwo;
use local_fixturetwo\app\PluginHookFacade as HookFacadeTwo;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Runtime\PluginVendorDirectory;

/*
 * The check of the root-mode CI job: boots a Moodle site whose two fixture
 * plugins were installed through Composer at the Moodle root, with no vendor/
 * inside either plugin, and prints the status of the library version check.
 *
 *   php check.php <moodle config.php> [--vendor=served|plugin]
 *
 * --vendor=served (the default) boots both plugins' kernels in one process and
 * checks that each holds its own container, component and facade slot, that
 * both are served by the same root vendor/, that the guard of each boot
 * stored nothing and that each status check is OK; then it runs the guard over
 * the vendor directory that serves local_fixtureone (PluginVendorDirectory).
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
$kernels = ['local_fixtureone' => KernelOne::class, 'local_fixturetwo' => KernelTwo::class];
$pluginDirs = [];

foreach (array_keys($kernels) as $name) {
    $dir = core_component::get_component_directory($name);

    if (!is_string($dir) || !is_dir($dir)) {
        $fail("Moodle does not know {$name}.");
    }

    echo "plugin directory ({$name}): {$dir}\n";

    if (file_exists($dir . '/vendor')) {
        $fail("{$name} has a vendor/ of its own; the root mode installs none.");
    }

    $pluginDirs[$name] = $dir;
}

$pluginDir = $pluginDirs[$component];
$vendorDir = $vendor === 'served' ? PluginVendorDirectory::of($pluginDir) : $pluginDir . '/vendor';
echo "guarded vendor directory ({$vendor}): {$vendorDir}\n";

if ($vendor === 'served') {
    // Fresh notice stores: what they hold after the boot comes from the guard
    // each kernel runs while it boots.
    $notices = [];

    foreach (array_keys($kernels) as $name) {
        $notices[$name] = new MoodleLibraryVersionNotice($name, new ErrorLogLogger());
        $notices[$name]->forget(array_keys($notices[$name]->stored()));
    }

    // Both kernels boot in this one process.
    foreach ($kernels as $name => $kernel) {
        try {
            $kernel::container();
        } catch (Throwable $throwable) {
            $fail("The kernel of {$name} did not boot: " . $throwable::class . ': ' . $throwable->getMessage());
        }

        echo "kernel ({$name}): booted\n";
    }

    // Each kernel resolves its own instance and slot.
    if (KernelOne::container() === KernelTwo::container()) {
        $fail('The two plugins share one container.');
    }

    foreach ($kernels as $name => $kernel) {
        if ($kernel::component()->componentName() !== $name) {
            $fail("The kernel of {$name} resolves the component " . $kernel::component()->componentName() . '.');
        }
    }

    if (AbstractFacade::slotOf(HookFacadeOne::class) !== FacadeOne::class || AbstractFacade::slotOf(HookFacadeTwo::class) !== FacadeTwo::class) {
        $fail('A plugin does not bind its own facade slot.');
    }

    if (HookFacadeOne::getFacadeRoot() === HookFacadeTwo::getFacadeRoot()) {
        $fail('The two plugins share one hook manager.');
    }

    echo "isolation: own container, component and facade slot per plugin\n";

    foreach ($kernels as $name => $kernel) {
        foreach ($notices[$name]->stored() as $record) {
            $fail(sprintf('The guard of the %s boot reported %s: %s', $name, $record['kind'], (string) ($record['reason'] ?? $record['package'])));
        }

        $report = (new MoodleLibraryVersionCheck($kernel))->get_result();
        echo "status report ({$name}): " . $report->get_status() . ' (' . $report->get_summary() . ")\n";

        if ($report->get_status() !== result::OK) {
            $fail("The status check of {$name} is not OK.");
        }
    }

    // Both plugins are served by the one root vendor/ (checked after the
    // guards, so a vendor resolution that misses it reports through them).
    $served = array_map(static fn (string $dir): string => (string) realpath(PluginVendorDirectory::of($dir)), $pluginDirs);
    echo 'served vendor directories: ' . implode(', ', $served) . "\n";

    if (count(array_unique($served)) !== 1 || in_array('', $served, true)) {
        $fail('The two plugins are not served by the same root vendor/.');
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
