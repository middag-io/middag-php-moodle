<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Facade;

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Each product's facade base has its own slot, bound after the compile.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class MoodleFacadeSlotTest extends KernelTestCase
{
    #[Test]
    public function eachProductResolvesItsFacadesFromItsOwnSlot(): void
    {
        ProductAKernel::init();
        ProductBKernel::init();

        self::assertSame('local_producta', ProductAGreeterFacade::getFacadeRoot()->greet());
        self::assertSame('local_productb', ProductBGreeterFacade::getFacadeRoot()->greet());
    }

    #[Test]
    public function theSlotIsBoundOnlyAfterTheCompile(): void
    {
        $bound = null;
        FixtureComposition::$builders[ProductAKernel::class] = static function () use (&$bound): ContainerBuilder {
            try {
                ProductAGreeterFacade::getFacadeRoot();
                $bound = true;
            } catch (RuntimeException) {
                $bound = false;
            }

            return FixtureComposition::compile('local_producta');
        };

        ProductAKernel::init();

        self::assertFalse($bound);
        self::assertSame('local_producta', ProductAGreeterFacade::getFacadeRoot()->greet());
    }
}
