<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

namespace Middag\Moodle\Tests\Runtime;

use LogicException;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Facade\HookFacade;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBModel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginCKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\SharedSlotModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A plugin's Model base must own its slot, and an occupied facade slot is
 * replaced with a warning.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelSlotsTest extends KernelTestCase
{
    #[Test]
    public function aModelBaseOnTheDefaultSlotIsRefused(): void
    {
        PluginCKernel::$model = SharedSlotModel::class;

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString(SharedSlotModel::class, $cause->getMessage());
        self::assertStringContainsString('OwnsModelSlot', $cause->getMessage());
    }

    #[Test]
    public function aPluginOnTheDefaultFacadeSlotIsRefusedAtBoot(): void
    {
        PluginCKernel::$facade = AbstractFacade::class;
        $bound = false;
        FixtureComposition::$builders[PluginCKernel::class] = static function () use (&$bound): ContainerBuilder {
            $bound = true;

            return FixtureComposition::compile('local_pluginc');
        };

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString('facadeSlot()', $cause->getMessage());
        self::assertFalse($bound, 'Nothing was built or bound before the refusal.');
    }

    #[Test]
    public function aFacadeBaseWhoseSlotIsAnotherClassIsRefusedAtBoot(): void
    {
        // A facade of plugin A answers plugin A's base as its slot, not itself.
        PluginCKernel::$facade = PluginAGreeterFacade::class;
        $bound = false;
        FixtureComposition::$builders[PluginCKernel::class] = static function () use (&$bound): ContainerBuilder {
            $bound = true;

            return FixtureComposition::compile('local_pluginc');
        };

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString('its slot is ' . PluginAFacade::class, $cause->getMessage());
        self::assertFalse($bound, 'Nothing was built or bound before the refusal.');
    }

    #[Test]
    public function aHookFacadeWithoutSubclassIsNotHandedToAPluginComposition(): void
    {
        $builder = new ContainerBuilder();

        // Off the default slot, the framework defaults hand a plugin no HookFacade.
        self::assertSame([], FrameworkDefaults::register($builder, [], false));
        self::assertNotContains(HookFacade::class, FrameworkDefaults::register(new ContainerBuilder(), [PluginAGreeterFacade::class], false));
    }

    #[Test]
    public function anOccupiedSlotIsReplacedWithAWarning(): void
    {
        PluginAKernel::init();

        // Plugin C shares plugin A's facade slot only; its Model slot is its own.
        PluginCKernel::$model = PluginBModel::class;
        RecordingLogger::$records = [];
        FixtureComposition::$builders[PluginCKernel::class] = (static fn (): ContainerBuilder => FixtureComposition::compile('local_pluginc', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, RecordingLogger::class)
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }));

        PluginCKernel::init();

        $warnings = array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === 'warning');
        self::assertNotSame([], $warnings);
        self::assertStringContainsString('already held another container', array_values($warnings)[0]['message']);
    }

    private function bootFailure(): ?\Throwable
    {
        try {
            PluginCKernel::init();
        } catch (KernelBootException $kernelBootException) {
            return $kernelBootException->getPrevious();
        }

        self::fail('The boot must fail.');
    }
}
