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
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * `Kernel::swap()` delegates to the swap registry of its own product's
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

        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));
    }

    #[Test]
    public function aSwapClearsTheResolvedFacadeInstance(): void
    {
        ProductAKernel::init();
        self::assertSame('local_producta', ProductAGreeterFacade::greet());

        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', ProductAGreeterFacade::greet());
    }

    #[Test]
    public function aKernelSwapAfterAFacadeSwapKeepsTheNewOverride(): void
    {
        ProductAKernel::init();
        ProductAGreeterFacade::swap(new FixtureGreeter('first'));

        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('second'));

        self::assertSame('second', ProductAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('second', ProductAGreeterFacade::greet());
    }

    #[Test]
    public function aSwapStaysInItsProduct(): void
    {
        ProductAKernel::init();
        ProductBKernel::init();

        ProductAKernel::swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', ProductAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('local_productb', ProductBKernel::get(FixtureGreeter::class)->greet());
    }
}
