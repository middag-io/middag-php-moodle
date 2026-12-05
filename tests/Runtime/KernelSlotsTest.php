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
use Middag\Framework\Kernel\Facade\HookFacade;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\DefaultSlotFacade;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBModel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductCKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\SharedSlotModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A product's facade base and Model base must own their slots; a facade on
 * the default slot is refused before anything is bound.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class KernelSlotsTest extends KernelTestCase
{
    #[Test]
    public function aProductOnTheDefaultFacadeSlotIsRefusedAtBoot(): void
    {
        ProductCKernel::$facade = DefaultSlotFacade::class;

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString(DefaultSlotFacade::class, $cause->getMessage());
        self::assertStringContainsString(ProductCKernel::class, $cause->getMessage());
        self::assertArrayNotHasKey(ProductCKernel::class, FixtureComposition::$builds, 'Nothing is built or bound.');
    }

    #[Test]
    public function aHookFacadeWithoutSubclassIsRefusedAtBoot(): void
    {
        FixtureComposition::$builders[ProductCKernel::class] = static function (): never {
            (new MoodleBootstrap('local_productc', 'local_productc_failed'))->checkFacadeSlots([HookFacade::class]);

            self::fail('The default HookFacade must be refused.');
        };

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString(HookFacade::class, $cause->getMessage());
        self::assertStringContainsString('local_productc', $cause->getMessage());
    }

    #[Test]
    public function aModelBaseOnTheDefaultSlotIsRefused(): void
    {
        ProductCKernel::$model = SharedSlotModel::class;

        $cause = $this->bootFailure();

        self::assertInstanceOf(LogicException::class, $cause);
        self::assertStringContainsString(SharedSlotModel::class, $cause->getMessage());
        self::assertStringContainsString('OwnsModelSlot', $cause->getMessage());
    }

    #[Test]
    public function anOccupiedSlotIsReplacedWithAWarning(): void
    {
        ProductAKernel::init();

        // Product C shares product A's facade slot only; its Model slot is its own.
        ProductCKernel::$model = ProductBModel::class;
        RecordingLogger::$records = [];
        FixtureComposition::$builders[ProductCKernel::class] = (static fn (): ContainerBuilder => FixtureComposition::compile('local_productc', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, RecordingLogger::class)
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }));

        ProductCKernel::init();

        $warnings = array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === 'warning');
        self::assertNotSame([], $warnings);
        self::assertStringContainsString('already held another container', array_values($warnings)[0]['message']);
    }

    private function bootFailure(): ?\Throwable
    {
        try {
            ProductCKernel::init();
        } catch (KernelBootException $kernelBootException) {
            return $kernelBootException->getPrevious();
        }

        self::fail('The boot must fail.');
    }
}
