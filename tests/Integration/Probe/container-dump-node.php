<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_fixtureone\app\Kernel;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/*
 * One request of a cluster node, run in a fresh process by the container
 * dump tests: the site's config.php with `$CFG->localcachedir` (and, when
 * given, `$CFG->localcachedirpurged`) set before lib/setup.php, as a node's
 * own config.php would. It calls make_localcache_directory() as a Moodle
 * request does, boots the first fixture plugin and prints, as JSON, the
 * dump path, whether a dump was left after that call and whether the boot
 * compiled.
 *
 * With a third argument `late`, the boot comes first and Moodle's call
 * after it, as in a request whose first use of the local cache directory
 * follows the boot; `exists` then says whether the dump survived that call.
 *
 * Usage: php container-dump-node.php <localcachedir> [<localcachedirpurged> [late]]
 */

define('CLI_SCRIPT', true);

$root = (string) getenv('MIDDAG_MOODLE_ROOT');
$settings = '$CFG->localcachedir = ' . var_export($argv[1], true) . ';';

if (isset($argv[2])) {
    $settings .= ' $CFG->localcachedirpurged = ' . (int) $argv[2] . ';';
}

$config = str_replace('__DIR__', var_export($root, true), (string) file_get_contents($root . '/config.php'));
$config = (string) preg_replace('/^(\s*require_once.*setup\.php.*)$/m', $settings . "\n$1", $config, 1, $count);

if ($count !== 1) {
    fwrite(STDERR, 'The config.php of the site has no lib/setup.php line.');

    exit(2);
}

$file = (string) tempnam(sys_get_temp_dir(), 'it-node-config-');
file_put_contents($file, $config);

try {
    require $file;
} finally {
    unlink($file);
}

require_once $CFG->dirroot . '/local/fixtureone/lib.php';

// A dump of any key under this node, before and after Moodle's call.
$dumps = static fn (): array => glob($CFG->localcachedir . '/middag/container/local_fixtureone/*.php') ?: [];
$late = ($argv[3] ?? '') === 'late';

if (!$late) {
    make_localcache_directory('');
}

$kept = $dumps() !== [];
$compiled = Kernel::container() instanceof ContainerBuilder;

if ($late) {
    make_localcache_directory('');
}

// The key is read after the boot, as the composition read it.
$cache = new MoodleContainerCache('local_fixtureone', Environment::getEnvironment(), MoodleContainerCache::debug());

echo json_encode(['path' => $cache->path(), 'kept' => $kept, 'compiled' => $compiled, 'exists' => is_file($cache->path())]);
