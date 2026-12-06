<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Support\Fixture\MoodleDiHook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The hook callback registers the exports without booting a kernel, and the
 * factory builds the kernel at the first resolution.
 *
 * @internal
 */
#[CoversClass(DiBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class DiBridgeHookTimingTest extends KernelTestCase
{
    #[Test]
    public function theHookCallbackRegistersWithoutBooting(): void
    {
        $hook = new MoodleDiHook();

        $this->exportToMoodleDi($hook);

        self::assertArrayHasKey(FixtureGreeter::class, $hook->definitions);
        self::assertSame([FixtureGreeter::class], DiBridgeSupport::getExportedServiceIds('local_plugina'));
        self::assertSame([], FixtureComposition::$builds);
    }

    #[Test]
    public function theFactoryBootsOnFirstResolution(): void
    {
        $hook = new MoodleDiHook();
        $this->exportToMoodleDi($hook);

        $service = $hook->get(FixtureGreeter::class);

        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
        self::assertSame(PluginAKernel::get(FixtureGreeter::class), $service);
        self::assertSame($service, $hook->get(FixtureGreeter::class));
        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
    }

    /** The plugin's di_configuration callback, in the shape a consumer root writes. */
    private function exportToMoodleDi(MoodleDiHook $hook): void
    {
        DiBridgeSupport::registerExport('local_plugina', FixtureGreeter::class, static fn (): object => PluginAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_plugina');
    }
}
