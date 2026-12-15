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

use Middag\Moodle\Runtime\PluginVendorDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The vendor directory the library version guard compares: the plugin's own
 * for a ZIP install, the root one for a Composer install at the Moodle root.
 *
 * @internal
 */
#[CoversClass(PluginVendorDirectory::class)]
final class PluginVendorDirectoryTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/mdl-vendor-dir-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir($this->root . '/moodle/public/local/example', 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
    }

    #[Test]
    public function aZipPluginKeepsItsOwnVendorDirectory(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';
        mkdir($plugin . '/vendor/composer', 0o777, true);
        // A root vendor that also holds the library does not take its place.
        mkdir($this->root . '/moodle/vendor/middag-io/moodle', 0o777, true);

        self::assertSame($plugin . '/vendor', PluginVendorDirectory::of($plugin));
    }

    #[Test]
    public function aRootInstallUsesTheRootVendorDirectory(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';
        mkdir($this->root . '/moodle/vendor/middag-io/moodle', 0o777, true);

        self::assertSame($this->root . '/moodle/vendor', PluginVendorDirectory::of($plugin));
    }

    #[Test]
    public function aProjectThatHoldsMoodleIsFoundAboveIt(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';
        mkdir($this->root . '/vendor/middag-io/moodle', 0o777, true);

        self::assertSame($this->root . '/vendor', PluginVendorDirectory::of($plugin . '/'));
    }

    #[Test]
    public function aVendorDirectoryWithoutAComposerSetIsSkipped(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';
        // A directory named vendor that is no Composer set and holds no library.
        mkdir($this->root . '/moodle/public/vendor/other', 0o777, true);
        mkdir($this->root . '/moodle/vendor/middag-io/moodle', 0o777, true);

        self::assertSame($this->root . '/moodle/vendor', PluginVendorDirectory::of($plugin));
    }

    #[Test]
    public function aComposerSetWithoutTheLibraryEndsTheWalk(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';
        // Moodle's own vendor directory holds no MIDDAG library; a vendor
        // directory above it belongs to another project and is not used.
        mkdir($this->root . '/moodle/vendor/composer', 0o777, true);
        mkdir($this->root . '/vendor/middag-io/moodle', 0o777, true);

        self::assertSame($plugin . '/vendor', PluginVendorDirectory::of($plugin));
    }

    #[Test]
    public function withNoVendorDirectoryTheAnswerIsThePluginsOwnPath(): void
    {
        $plugin = $this->root . '/moodle/public/local/example';

        self::assertSame($plugin . '/vendor', PluginVendorDirectory::of($plugin));
    }

    #[Test]
    public function anUnknownPluginDirectoryKeepsThePreviousAnswer(): void
    {
        self::assertSame('/vendor', PluginVendorDirectory::of(null));
        self::assertSame('/vendor', PluginVendorDirectory::of(''));
    }

    private function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach ((array) scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..' || !\is_string($entry)) {
                continue;
            }

            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->remove($path) : unlink($path);
        }

        rmdir($dir);
    }
}
