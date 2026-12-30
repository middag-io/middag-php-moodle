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

use Middag\Framework\Logging\LogTrace;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\DumpDirectory;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The start of a new version leaves one line, which the log of production has
 * with the default logger.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class VersionMarkTest extends KernelTestCase
{
    private string $plugin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plugin = DumpDirectory::create();
        $GLOBALS['__middag_test_component_dirs'] = ['local_plugina' => $this->plugin];
        $this->onDisk('2026010100');
        $GLOBALS['__middag_test_config']['version'] = '2026010100';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_component_dirs']);
        DumpDirectory::remove($this->plugin);
        parent::tearDown();
    }

    /** The version is one that the plugin declares, and not the number that Moodle installs. */
    #[Test]
    public function eachVersionIsSaidOnceAlsoInAnotherProcess(): void
    {
        $lines = $this->start('1.5.0');
        self::assertCount(1, $lines);
        self::assertStringContainsString('[middag.warning]', $lines[0]);
        self::assertStringContainsString('1.5.0', $lines[0]);

        self::assertSame([], $this->start('1.5.0'));
        self::assertCount(1, $this->start('1.6.0'));
        self::assertSame([], $this->start('1.6.0'));
    }

    /** A plugin that declares none has the number of its version.php. */
    #[Test]
    public function theNumberOfMoodleIsTheVersionWhenThePluginDeclaresNone(): void
    {
        $lines = $this->start(null);
        self::assertCount(1, $lines);
        self::assertStringContainsString('2026010100', $lines[0]);
        self::assertSame([], $this->start(null));
    }

    #[Test]
    public function aVersionThatNobodyKnowsHasNoMark(): void
    {
        self::assertSame([], $this->start(LogTrace::UNKNOWN));
    }

    #[Test]
    public function aMarkThatCannotBeKeptStopsNothingAndIsNotSaid(): void
    {
        $GLOBALS['__middag_test_set_config_fails'] = true;

        self::assertSame([], $this->start('2026010100'));
        self::assertTrue(PluginAKernel::container()->has(LogTrace::class), 'the plugin started');

        unset($GLOBALS['__middag_test_set_config_fails']);
        self::assertCount(1, $this->start('2026010100'), 'the next start tries again');
    }

    /** The new files are on the disk, and the upgrade did not run; or the plugin was uninstalled and its folder stayed. */
    #[Test]
    public function aVersionThatMoodleDidNotInstallHasNoMark(): void
    {
        $this->onDisk('2026020200');
        self::assertSame([], $this->start('1.5.0'));
        unset($GLOBALS['__middag_test_config']['version']);
        self::assertSame([], $this->start('1.5.0'));
        self::assertArrayNotHasKey('middag_started_version', $GLOBALS['__middag_test_config']);

        $GLOBALS['__middag_test_config']['version'] = '2026020200';
        self::assertCount(1, $this->start('1.5.0'), 'after the upgrade');
    }

    /** The start before the upgrade may have written the container, so the mark does not wait for another compile. */
    #[Test]
    public function aStartFromTheDumpSaysItToo(): void
    {
        $directory = DumpDirectory::create();
        FixtureComposition::startFromTheDump(PluginAKernel::class, 'local_plugina', $directory, static function (ContainerBuilder $builder): void {
            $builder->setParameter(LogTrace::VERSION_PARAMETER, '2026010100');
        });

        try {
            self::assertStringContainsString('version_started', ErrorLogCapture::during(PluginAKernel::init(...)));
        } finally {
            DumpDirectory::remove($directory);
        }
    }

    /** The library answers `test` for the environment under that flag. */
    protected function runsWithoutTestFlag(): bool
    {
        return true;
    }

    private function onDisk(string $version): void
    {
        file_put_contents($this->plugin . '/version.php', "<?php \$plugin->version = {$version};");
    }

    /**
     * @param null|string $version what the plugin declares
     *
     * @return list<string>
     */
    private function start(?string $version): array
    {
        // As another process: no kernel is ready.
        (new ReflectionProperty(Kernel::class, 'instances'))->setValue(null, []);
        QueueComposition::install(extra: static function (ContainerBuilder $builder) use ($version): void {
            if ($version !== null) {
                $builder->setParameter(LogTrace::VERSION_PARAMETER, $version);
            }
        }, recordingLogger: false);

        return array_values(array_filter(
            explode("\n", ErrorLogCapture::during(PluginAKernel::init(...))),
            static fn (string $line): bool => str_contains($line, 'version_started'),
        ));
    }
}
