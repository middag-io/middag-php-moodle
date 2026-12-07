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

use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Framework\Kernel\Version\NullLibraryVersionNotice;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\SeenLibraryVersionNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The first boot runs the framework's library version guard over the
 * plugin's own `vendor/`; nothing the guard finds stops the plugin.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelLibraryGuardTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SeenLibraryVersionNotice::$notified = [];
    }

    #[Test]
    public function theGuardRunsOverThePluginsOwnVendor(): void
    {
        // The repository root holds a vendor directory Composer registered.
        $GLOBALS['__middag_test_component_dir'] = \dirname(__DIR__, 2);

        PluginAKernel::init();

        self::assertSame([], SeenLibraryVersionNotice::$notified, 'The own vendor directory is the one registered set: nothing to report.');
    }

    #[Test]
    public function aMissingVendorNeverStopsTheBoot(): void
    {
        $GLOBALS['__middag_test_component_dir'] = sys_get_temp_dir() . '/mdl-no-vendor-' . getmypid();

        PluginAKernel::init();

        self::assertCount(1, SeenLibraryVersionNotice::$notified);
        self::assertTrue(SeenLibraryVersionNotice::$notified[0]->isUnverifiable());
        self::assertSame('local_plugina', SeenLibraryVersionNotice::$notified[0]->component);
        self::assertSame('local_plugina', PluginAKernel::component()->componentName());
    }

    #[Test]
    public function aNullNoticeIsRefusedOnAHost(): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static fn (): ContainerBuilder => FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LibraryVersionNoticeInterface::class, NullLibraryVersionNotice::class);
        });

        try {
            PluginAKernel::init();
            self::fail('The null notice must fail the compile.');
        } catch (KernelBootException $kernelBootException) {
            $cause = $kernelBootException->getPrevious();
            self::assertInstanceOf(MoodleConfigurationException::class, $cause);
            self::assertStringContainsString(NullLibraryVersionNotice::class, $cause->getMessage());
        }
    }
}
