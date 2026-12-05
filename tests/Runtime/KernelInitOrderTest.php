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
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureModule;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * Kernel creation builds the container, binds the facade slot, and then runs
 * each module's register() and boot(), registers of every module first.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelInitOrderTest extends KernelTestCase
{
    #[Test]
    public function theFacadeSlotIsBoundThenEachModuleRegistersAndBoots(): void
    {
        $record = (static fn (string $name): Closure => static function (string $step) use ($name): void {
            FixtureComposition::$events[] = $name . '.' . $step . ':' . ProductAGreeterFacade::getFacadeRoot()->greet();
        });

        FixtureComposition::$modules[ProductAKernel::class] = [new FixtureModule($record('one')), new FixtureModule($record('two'))];

        ProductAKernel::init();

        self::assertSame([
            'build',
            'one.register:local_producta',
            'two.register:local_producta',
            'one.boot:local_producta',
            'two.boot:local_producta',
        ], FixtureComposition::$events);
    }
}
