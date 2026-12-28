<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\NoHost;

use Middag\Moodle\Runtime\Loader\MoodleHookfileLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MoodleHookfileLoader::class)]
final class MoodleHookfileLoaderNoHostTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['CFG']);
    }

    public function testDiscoverIsEmptyWithoutMoodleRuntime(): void
    {
        unset($GLOBALS['CFG']);

        // No $CFG roots and get_plugins_with_function() undefined: the plugin
        // contribution guard returns [] instead of fataling.
        self::assertSame([], (new MoodleHookfileLoader('local_example'))->discover());
    }

    public function testCfgRootsStillContributeWithoutPluginFunction(): void
    {
        $root = sys_get_temp_dir() . '/middag-nohost-' . uniqid('', false);
        mkdir($root . '/data', 0o777, true);
        mkdir($root . '/local', 0o777, true);
        $files = [$root . '/data/middaglib_hooks.php', $root . '/local/middaglib_hooks.php'];
        array_map(static fn (string $file): false|int => file_put_contents($file, "<?php\nreturn [];\n"), $files);

        $GLOBALS['CFG'] = (object) ['dataroot' => $root . '/data', 'dirroot' => $root];

        try {
            // With no get_config() the data folder is not turned on.
            self::assertSame([$files[1]], (new MoodleHookfileLoader('local_example'))->discover());
        } finally {
            array_map(unlink(...), $files);
            rmdir($root . '/data');
            rmdir($root . '/local');
            rmdir($root);
        }
    }
}
