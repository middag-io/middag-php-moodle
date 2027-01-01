<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use LogicException;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureModule;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAModel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Each plugin keeps its own kernel in a slot of the base kernel, keyed by
 * its class; a static entry reaches only its own plugin's kernel.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelSlotPerPluginTest extends KernelTestCase
{
    #[Test]
    public function componentNeverBoots(): void
    {
        self::assertSame('local_plugina', PluginAKernel::component()->componentName());
        self::assertSame([], FixtureComposition::$builds);
        self::assertSame([], $this->slot('instances'));
    }

    #[Test]
    public function buildReadsTheComponentDuringBoot(): void
    {
        $read = null;
        FixtureComposition::$builders[PluginAKernel::class] = static function () use (&$read): ContainerBuilder {
            $read = PluginAKernel::component()->componentName();

            return FixtureComposition::compile('local_plugina');
        };

        PluginAKernel::init();

        self::assertSame('local_plugina', $read);
    }

    #[Test]
    public function resetAllOutsideATestThrows(): void
    {
        // This process defines neither PHPUNIT_TEST nor BEHAT_SITE_RUNNING.
        self::assertFalse(\defined('PHPUNIT_TEST') || \defined('BEHAT_SITE_RUNNING'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('runs only under PHPUnit or Behat');

        PluginAKernel::resetAll();
    }

    #[Test]
    public function twoPluginKernelsKeepTheirOwnInstance(): void
    {
        $a = PluginAKernel::container();
        $b = PluginBKernel::container();

        self::assertNotSame($a, $b);
        self::assertSame('local_plugina', PluginAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('local_pluginb', PluginBKernel::get(FixtureGreeter::class)->greet());
        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
        self::assertSame(1, FixtureComposition::$builds[PluginBKernel::class]);
    }

    #[Test]
    public function aStaticEntryNeverReadsAnotherPluginsKernel(): void
    {
        PluginAKernel::init();

        self::assertArrayNotHasKey(PluginBKernel::class, FixtureComposition::$builds);
        self::assertSame('local_pluginb', PluginBKernel::get(FixtureGreeter::class)->greet());
        self::assertNotSame(PluginAKernel::container(), PluginBKernel::container());
        self::assertSame('local_pluginb', PluginBKernel::component()->componentName());
    }

    #[Test]
    public function aStaticEntryOnTheBaseClassThrows(): void
    {
        PluginAKernel::init();

        foreach ([
            static fn () => Kernel::init(),
            static fn (): ContainerInterface => Kernel::container(),
            static fn (): object => Kernel::get(FixtureGreeter::class),
            static fn (): HostComponentContextInterface => Kernel::component(),
            static fn (): Request => Kernel::request(),
        ] as $call) {
            try {
                $call();
                self::fail('A static call on the base kernel must throw.');
            } catch (LogicException $exception) {
                self::assertStringContainsString("plugin's own Kernel class", $exception->getMessage());
            }
        }
    }

    #[Test]
    public function resetAllEmptiesEverySlot(): void
    {
        PluginAKernel::init();
        FixtureComposition::$builders[PluginBKernel::class] = static fn (): never => throw new RuntimeException('broken');

        try {
            PluginBKernel::init();
        } catch (KernelBootException) {
        }

        Kernel::resetAll();

        foreach (['instances', 'components', 'booting', 'failedBoots'] as $slot) {
            self::assertSame([], $this->slot($slot), $slot);
        }
    }

    #[Test]
    public function aFailedBuildKeepsNoHalfBuiltKernel(): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static fn (): never => throw new RuntimeException('broken build');

        try {
            PluginAKernel::init();
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            self::assertSame(PluginAKernel::class, $kernelBootException->kernelClass());
            self::assertInstanceOf(RuntimeException::class, $kernelBootException->getPrevious());
        }

        self::assertSame([], $this->slot('instances'));
    }

    #[Test]
    public function aFailedBootUnbindsItsSlots(): void
    {
        FixtureComposition::$modules[PluginAKernel::class] = [
            new FixtureModule(static function (string $step): void {
                if ($step === 'boot') {
                    throw new RuntimeException('module boot failed');
                }
            }),
        ];

        try {
            ErrorLogCapture::during(PluginAKernel::init(...));
            self::fail('The boot must fail.');
        } catch (KernelBootException) {
        }

        self::assertNull($this->facadeContainer(PluginAFacade::class));
        self::assertNull(PluginAModel::getEventDispatcher());
        self::assertNull(PluginAModel::getConnectionResolver());
    }

    #[Test]
    public function aFailedBootIsTriedOncePerProcess(): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static fn (): never => throw new RuntimeException('broken build');

        try {
            PluginAKernel::init();
        } catch (KernelBootException $kernelBootException) {
            self::assertFalse($kernelBootException->isRepeat());
        }

        try {
            PluginAKernel::get(FixtureGreeter::class);
            self::fail('A later call must rethrow.');
        } catch (KernelBootException $kernelBootException) {
            self::assertSame($kernelBootException, $kernelBootException);
            self::assertTrue($kernelBootException->isRepeat());
        }

        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
        self::assertNull(PluginBModel::getEventDispatcher());
    }

    #[Test]
    public function aReentrantCallDuringBootThrows(): void
    {
        FixtureComposition::$modules[PluginAKernel::class] = [
            new FixtureModule(static function (string $step): void {
                if ($step === 'boot') {
                    PluginAKernel::get(FixtureGreeter::class);
                }
            }),
        ];

        try {
            ErrorLogCapture::during(PluginAKernel::init(...));
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            $cause = $kernelBootException->getPrevious();
            self::assertInstanceOf(LogicException::class, $cause);
            self::assertStringContainsString(PluginAKernel::class . ' is still booting', $cause->getMessage());
        }

        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
    }

    protected function runsWithoutTestFlag(): bool
    {
        return $this->name() === 'resetAllOutsideATestThrows';
    }

    /**
     * @return array<mixed>
     */
    private function slot(string $name): array
    {
        $value = (new ReflectionProperty(Kernel::class, $name))->getValue();

        return \is_array($value) ? $value : [];
    }

    /**
     * @param class-string<AbstractFacade> $facade
     */
    private function facadeContainer(string $facade): mixed
    {
        $slots = (new ReflectionProperty(AbstractFacade::class, 'slots'))->getValue();

        return \is_array($slots) ? ($slots[$facade]['container'] ?? null) : null;
    }
}
