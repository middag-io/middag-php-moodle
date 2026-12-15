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

use Closure;
use core\check\result;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;

/**
 * The status check runs the guard without a kernel when the report renders.
 * The Moodle part (the status report, two plugins) is an integration test.
 *
 * @internal
 */
#[CoversClass(MoodleLibraryVersionCheck::class)]
#[RunTestsInSeparateProcesses]
final class MoodleLibraryVersionCheckTest extends KernelTestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/mdl-version-check-' . getmypid();
        // A ZIP install: the plugin's vendor/ holds a Composer set, so the
        // guard compares it and never walks up through the temp directory.
        @mkdir($this->root . '/plugina/vendor/composer', 0o777, true);
        @mkdir($this->root . '/other/vendor', 0o777, true);
        $GLOBALS['__middag_test_component_dir'] = $this->root . '/plugina';
        unset($GLOBALS['__middag_test_cache_store']);
        // The check logs through ErrorLogLogger: keep its lines out of the test output.
        ini_set('error_log', $this->root . '/error.log');
    }

    protected function tearDown(): void
    {
        @unlink($this->root . '/error.log');
        @rmdir($this->root . '/plugina/vendor/composer');
        @rmdir($this->root . '/plugina/vendor');
        @rmdir($this->root . '/other/vendor');
        @rmdir($this->root . '/plugina');
        @rmdir($this->root . '/other');
        @rmdir($this->root);
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_component_dir']);

        parent::tearDown();
    }

    #[Test]
    public function theCheckRunsTheGuardWithoutAKernel(): void
    {
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.10')))->get_result();

        self::assertSame(result::OK, $result->get_status());
        self::assertSame([], FixtureComposition::$builds, 'No kernel is built.');
    }

    #[Test]
    public function aMismatchIsAnError(): void
    {
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9')))->get_result();

        self::assertSame(result::ERROR, $result->get_status());
        self::assertStringContainsString('v2.0.0-rc.9', $result->get_details());
        self::assertStringContainsString('may not be active', $result->get_details());
    }

    #[Test]
    public function aSolvedMismatchLeavesTheScreen(): void
    {
        (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9')))->get_result();

        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.10')))->get_result();

        self::assertSame(result::OK, $result->get_status());
    }

    #[Test]
    public function anUnverifiableResultReachesTheNotice(): void
    {
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, static fn (): ?array => null))->get_result();

        self::assertSame(result::WARNING, $result->get_status());
    }

    #[Test]
    public function theNoticeEscapesPluginAndVersion(): void
    {
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9<b>', 'acme/<i>other')))->get_result();

        self::assertStringContainsString('&lt;b&gt;', $result->get_details());
        self::assertStringNotContainsString('<b>', $result->get_details());
        self::assertStringNotContainsString('<i>', $result->get_details());
    }

    #[Test]
    public function theNoticeShowsNoAbsolutePath(): void
    {
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9')))->get_result();

        self::assertStringNotContainsString($this->root, $result->get_summary() . $result->get_details());
    }

    #[Test]
    public function aPluginThatAlwaysBootsFirstStillShowsTheMix(): void
    {
        // The plugin boots before the report renders, as on every page.
        PluginAKernel::init();

        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9')))->get_result();

        self::assertSame(result::ERROR, $result->get_status());
        self::assertStringContainsString('v2.0.0-rc.9', $result->get_details());
    }

    #[Test]
    public function anUninstalledPluginClearsItsNotice(): void
    {
        $notice = new MoodleLibraryVersionNotice('local_plugina', new NullLogger());
        (new MoodleLibraryVersionCheck(PluginAKernel::class, $this->sets('v2.0.0-rc.9')))->get_result();
        self::assertCount(1, $notice->stored());

        // The other plugin is gone: only the plugin's own set is registered.
        $own = $this->sets('v2.0.0-rc.10');
        $alone = static fn (): array => \array_slice($own(), 0, 1, true);
        $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $alone))->get_result();

        self::assertSame(result::OK, $result->get_status());
        self::assertSame([], $notice->stored());
    }

    #[Test]
    public function aRootInstallComparesTheRootVendorDirectory(): void
    {
        // Composer at the Moodle root: no vendor/ in the plugin, the library
        // in the root vendor directory, which is the registered set.
        $plugin = $this->root . '/site/public/local/plugina';
        $vendor = $this->root . '/site/vendor';
        @mkdir($plugin, 0o777, true);
        @mkdir($vendor . '/middag-io/moodle', 0o777, true);
        $GLOBALS['__middag_test_component_dir'] = $plugin;

        try {
            $sets = static fn (): array => [$vendor => ['root' => ['name' => 'acme/site'], 'versions' => [
                'middag-io/framework' => ['version' => '2.0.0.0-RC10', 'pretty_version' => 'v2.0.0-rc.10'],
            ]]];
            $result = (new MoodleLibraryVersionCheck(PluginAKernel::class, $sets))->get_result();

            self::assertSame(result::OK, $result->get_status(), $result->get_details());
        } finally {
            foreach ([$vendor . '/middag-io/moodle', $vendor . '/middag-io', $vendor, $plugin, \dirname($plugin), \dirname($plugin, 2), $this->root . '/site'] as $dir) {
                @rmdir($dir);
            }
        }
    }

    #[Test]
    public function theNameCarriesTheComponent(): void
    {
        $check = new MoodleLibraryVersionCheck(PluginAKernel::class);

        self::assertStringContainsString('local_plugina', $check->get_name());
        self::assertSame('local_plugina', $check->get_component());
    }

    /**
     * The registered sets: the plugin's own and another plugin's, which
     * ships the given framework version.
     *
     * @return Closure(): array<string, mixed>
     */
    private function sets(string $otherVersion, string $otherName = 'acme/other'): Closure
    {
        $own = $this->root . '/plugina/vendor';
        $other = $this->root . '/other/vendor';

        return static fn (): array => [
            $own => ['root' => ['name' => 'acme/plugina'], 'versions' => [
                'middag-io/framework' => ['version' => '2.0.0.0-RC10', 'pretty_version' => 'v2.0.0-rc.10'],
            ]],
            $other => ['root' => ['name' => $otherName], 'versions' => [
                'middag-io/framework' => ['version' => str_replace(['v2.0.0-rc.', '<b>'], ['2.0.0.0-RC', ''], $otherVersion), 'pretty_version' => $otherVersion],
            ]],
        ];
    }
}
