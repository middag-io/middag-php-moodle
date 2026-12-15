<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * The negative proof of the root-mode CI job: rewrites an installed copy of
 * PluginVendorDirectory so that of() answers <plugin>/vendor, the path the
 * guard used before the root mode was supported. Only ever run on the mirror
 * the job installs in the site's vendor/, never on this checkout.
 *
 *   php revert-vendor-resolution.php <path to PluginVendorDirectory.php>
 */

$file = realpath($argv[1] ?? '');

if ($file === false || !is_file($file) || !str_contains(str_replace('\\', '/', $file), '/vendor/middag-io/moodle/')) {
    fwrite(STDERR, "Usage: php revert-vendor-resolution.php <site>/vendor/middag-io/moodle/src/Runtime/PluginVendorDirectory.php\n");

    exit(1);
}

$source = (string) file_get_contents($file);
$patched = preg_replace(
    '/(public static function of\(\?string \$pluginDir\): string\s*\{)/',
    "$1\n        return rtrim((string) \$pluginDir, '/\\\\\\\\') . '/vendor';\n",
    $source,
    1,
    $count,
);

if ($count !== 1 || !is_string($patched)) {
    fwrite(STDERR, "The signature of PluginVendorDirectory::of() was not found: patch not applied.\n");

    exit(1);
}

file_put_contents($file, $patched);

if (function_exists('opcache_invalidate')) {
    opcache_invalidate($file, true);
}

echo "reverted: {$file}\n";
