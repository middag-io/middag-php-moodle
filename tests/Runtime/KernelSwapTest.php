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

use LogicException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * `Kernel::swap()` delegates to the swap registry of its own plugin's
 * container and clears the resolved facade instance of its own slot.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelSwapTest extends KernelTestCase
{
    #[Test]
    public function aSwapBeforeTheBootThrows(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('before the kernel of');

        PluginAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));
    }

    #[Test]
    public function aSwapClearsTheResolvedFacadeInstance(): void
    {
        PluginAKernel::init();
        self::assertSame('local_plugina', PluginAGreeterFacade::greet());

        PluginAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', PluginAGreeterFacade::greet());
    }

    #[Test]
    public function aKernelSwapAfterAFacadeSwapKeepsTheNewOverride(): void
    {
        PluginAKernel::init();
        PluginAGreeterFacade::swap(new FixtureGreeter('first'));

        PluginAKernel::swap(FixtureGreeter::class, new FixtureGreeter('second'));

        self::assertSame('second', PluginAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('second', PluginAGreeterFacade::greet());
    }

    #[Test]
    public function aSwapStaysInItsPlugin(): void
    {
        PluginAKernel::init();
        PluginBKernel::init();

        PluginAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', PluginAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('local_pluginb', PluginBKernel::get(FixtureGreeter::class)->greet());
    }
}
