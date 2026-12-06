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
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureModule;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAModel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Each product keeps its own kernel in a slot of the base kernel, keyed by
 * its class; a static entry reaches only its own product's kernel.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelSlotPerProductTest extends KernelTestCase
{
    #[Test]
    public function componentNeverBoots(): void
    {
        self::assertSame('local_producta', ProductAKernel::component()->componentName());
        self::assertSame([], FixtureComposition::$builds);
        self::assertSame([], $this->slot('instances'));
    }

    #[Test]
    public function buildReadsTheComponentDuringBoot(): void
    {
        $read = null;
        FixtureComposition::$builders[ProductAKernel::class] = static function () use (&$read): ContainerBuilder {
            $read = ProductAKernel::component()->componentName();

            return FixtureComposition::compile('local_producta');
        };

        ProductAKernel::init();

        self::assertSame('local_producta', $read);
    }

    #[Test]
    public function resetAllOutsideATestThrows(): void
    {
        // This process defines neither PHPUNIT_TEST nor BEHAT_SITE_RUNNING.
        self::assertFalse(\defined('PHPUNIT_TEST') || \defined('BEHAT_SITE_RUNNING'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('runs only under PHPUnit or Behat');

        ProductAKernel::resetAll();
    }

    #[Test]
    public function twoProductKernelsKeepTheirOwnInstance(): void
    {
        $a = ProductAKernel::container();
        $b = ProductBKernel::container();

        self::assertNotSame($a, $b);
        self::assertSame('local_producta', ProductAKernel::get(FixtureGreeter::class)->greet());
        self::assertSame('local_productb', ProductBKernel::get(FixtureGreeter::class)->greet());
        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
        self::assertSame(1, FixtureComposition::$builds[ProductBKernel::class]);
    }

    #[Test]
    public function aStaticEntryNeverReadsAnotherProductsKernel(): void
    {
        ProductAKernel::init();

        self::assertArrayNotHasKey(ProductBKernel::class, FixtureComposition::$builds);
        self::assertSame('local_productb', ProductBKernel::get(FixtureGreeter::class)->greet());
        self::assertNotSame(ProductAKernel::container(), ProductBKernel::container());
        self::assertSame('local_productb', ProductBKernel::component()->componentName());
    }

    #[Test]
    public function aStaticEntryOnTheBaseClassThrows(): void
    {
        ProductAKernel::init();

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
                self::assertStringContainsString("product's own Kernel class", $exception->getMessage());
            }
        }
    }

    #[Test]
    public function resetAllEmptiesEverySlot(): void
    {
        ProductAKernel::init();
        FixtureComposition::$builders[ProductBKernel::class] = static fn (): never => throw new RuntimeException('broken');

        try {
            ProductBKernel::init();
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
        FixtureComposition::$builders[ProductAKernel::class] = static fn (): never => throw new RuntimeException('broken build');

        try {
            ProductAKernel::init();
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            self::assertSame(ProductAKernel::class, $kernelBootException->kernelClass());
            self::assertInstanceOf(RuntimeException::class, $kernelBootException->getPrevious());
        }

        self::assertSame([], $this->slot('instances'));
    }

    #[Test]
    public function aFailedBootUnbindsItsSlots(): void
    {
        FixtureComposition::$modules[ProductAKernel::class] = [
            new FixtureModule(static function (string $step): void {
                if ($step === 'boot') {
                    throw new RuntimeException('module boot failed');
                }
            }),
        ];

        try {
            ProductAKernel::init();
            self::fail('The boot must fail.');
        } catch (KernelBootException) {
        }

        self::assertNull($this->facadeContainer(ProductAFacade::class));
        self::assertNull(ProductAModel::getEventDispatcher());
        self::assertNull(ProductAModel::getConnectionResolver());
    }

    #[Test]
    public function aFailedBootIsTriedOncePerProcess(): void
    {
        FixtureComposition::$builders[ProductAKernel::class] = static fn (): never => throw new RuntimeException('broken build');

        try {
            ProductAKernel::init();
        } catch (KernelBootException $kernelBootException) {
            self::assertFalse($kernelBootException->isRepeat());
        }

        try {
            ProductAKernel::get(FixtureGreeter::class);
            self::fail('A later call must rethrow.');
        } catch (KernelBootException $kernelBootException) {
            self::assertSame($kernelBootException, $kernelBootException);
            self::assertTrue($kernelBootException->isRepeat());
        }

        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
        self::assertNull(ProductBModel::getEventDispatcher());
    }

    #[Test]
    public function aReentrantCallDuringBootThrows(): void
    {
        FixtureComposition::$modules[ProductAKernel::class] = [
            new FixtureModule(static function (string $step): void {
                if ($step === 'boot') {
                    ProductAKernel::get(FixtureGreeter::class);
                }
            }),
        ];

        try {
            ProductAKernel::init();
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            $cause = $kernelBootException->getPrevious();
            self::assertInstanceOf(LogicException::class, $cause);
            self::assertStringContainsString(ProductAKernel::class . ' is still booting', $cause->getMessage());
        }

        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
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
