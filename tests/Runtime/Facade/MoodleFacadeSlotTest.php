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
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Each plugin's facade base has its own slot, bound after the compile.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class MoodleFacadeSlotTest extends KernelTestCase
{
    #[Test]
    public function eachPluginResolvesItsFacadesFromItsOwnSlot(): void
    {
        PluginAKernel::init();
        PluginBKernel::init();

        self::assertSame('local_plugina', PluginAGreeterFacade::getFacadeRoot()->greet());
        self::assertSame('local_pluginb', PluginBGreeterFacade::getFacadeRoot()->greet());
    }

    #[Test]
    public function theSlotIsBoundOnlyAfterTheCompile(): void
    {
        $bound = null;
        FixtureComposition::$builders[PluginAKernel::class] = static function () use (&$bound): ContainerBuilder {
            try {
                PluginAGreeterFacade::getFacadeRoot();
                $bound = true;
            } catch (RuntimeException) {
                $bound = false;
            }

            return FixtureComposition::compile('local_plugina');
        };

        PluginAKernel::init();

        self::assertFalse($bound);
        self::assertSame('local_plugina', PluginAGreeterFacade::getFacadeRoot()->greet());
    }
}
