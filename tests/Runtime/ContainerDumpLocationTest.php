<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Tests\Runtime\Fixture\DumpDirectory;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * The dump lives under `$CFG->localcachedir`, never in the plugin directory
 * or `$CFG->cachedir`; an unwritable directory fails the boot without a
 * fallback; the directory and the file take Moodle's permissions.
 *
 * @internal
 */
#[CoversClass(MoodleContainerCache::class)]
#[RunTestsInSeparateProcesses]
final class ContainerDumpLocationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        global $CFG;
        $this->directory = DumpDirectory::create();
        $CFG = new stdClass();
        $CFG->localcachedir = $this->directory . '/localcache';
        $CFG->cachedir = $this->directory . '/cache';
        $CFG->dirroot = $this->directory . '/moodle';
        $GLOBALS['__middag_test_component_dir'] = $this->directory . '/moodle/local/example';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_component_dir']);
        DumpDirectory::remove($this->directory);
    }

    #[Test]
    public function underLocalcachedirOutsideThePluginDirectory(): void
    {
        $cache = new MoodleContainerCache('local_example', 'prod', false, '2026120500');
        $cache->dump(FixtureComposition::compile('local_example'));

        self::assertStringStartsWith($this->directory . '/localcache/', $cache->path());
        self::assertFileExists($cache->path());
        self::assertDirectoryDoesNotExist($this->directory . '/cache');
        self::assertDirectoryDoesNotExist($this->directory . '/moodle');
    }

    #[Test]
    public function anUnwritableDirectoryFailsTheBoot(): void
    {
        global $CFG;
        mkdir($CFG->localcachedir, 0o555);

        $cache = new MoodleContainerCache('local_example', 'prod', false, '2026120500');

        try {
            $cache->dump(FixtureComposition::compile('local_example'));
            self::fail('An unwritable local cache directory must fail the boot.');
        } catch (RuntimeException $runtimeException) {
            self::assertStringContainsString('local_example', $runtimeException->getMessage());
        }

        self::assertNull($cache->load());
        self::assertSame([], glob($this->directory . '/*/*.php') ?: []);
    }

    #[Test]
    public function theDumpTakesMoodlesPermissions(): void
    {
        global $CFG;
        $CFG->directorypermissions = 0o750;
        $CFG->filepermissions = 0o640;

        $cache = new MoodleContainerCache('local_example', 'prod', false, '2026120500');
        $cache->dump(FixtureComposition::compile('local_example'));

        self::assertSame(0o640, fileperms($cache->path()) & 0o777);
        self::assertSame(0o750, fileperms(\dirname($cache->path())) & 0o777 & ~umask());
    }
}
