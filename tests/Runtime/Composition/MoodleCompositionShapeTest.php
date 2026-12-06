<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureModule;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAModel;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The shape of a consumer root: every static entry of the product's Kernel
 * reaches one instance, the first call boots it, and the facade and Model
 * slots are bound before the modules boot.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class MoodleCompositionShapeTest extends KernelTestCase
{
    #[Test]
    public function everyEntryReachesTheSameInstance(): void
    {
        $container = ProductAKernel::container();

        ProductAKernel::init();
        self::assertSame($container, ProductAKernel::container());
        self::assertSame($container->get(FixtureGreeter::class), ProductAKernel::get(FixtureGreeter::class));
        self::assertSame(ProductAKernel::get(FixtureGreeter::class), ProductAGreeterFacade::getFacadeRoot());
        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
    }

    #[Test]
    public function theFirstCallBoots(): void
    {
        self::assertSame([], FixtureComposition::$builds);

        self::assertSame('local_producta', ProductAKernel::get(FixtureGreeter::class)->greet());

        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
    }

    #[Test]
    public function theSlotsAreBoundBeforeModuleBoot(): void
    {
        $seen = [];
        FixtureComposition::$modules[ProductAKernel::class] = [
            new FixtureModule(static function (string $step) use (&$seen): void {
                $seen[$step] = [
                    'facade' => ProductAGreeterFacade::getFacadeRoot()->greet(),
                    'dispatcher' => ProductAModel::getEventDispatcher() instanceof EventDispatcherInterface,
                ];
            }),
        ];

        ProductAKernel::init();

        self::assertSame(['facade' => 'local_producta', 'dispatcher' => true], $seen['register']);
        self::assertSame(['facade' => 'local_producta', 'dispatcher' => true], $seen['boot']);
    }

    #[Test]
    public function theBootBindsMoodlesDatabaseOnTheModelBase(): void
    {
        global $DB;
        $DB = null;

        // The boot needs no $DB: the connection is a lazy proxy.
        ProductAKernel::init();

        $resolver = ProductAModel::getConnectionResolver();
        self::assertNotNull($resolver);
        self::assertInstanceOf(ConnectionAdapterInterface::class, $resolver->connection());

        $DB = $this->createMock(moodle_database::class);
        $DB->expects(self::once())->method('get_record')->with('user', ['id' => 2])->willReturn((object) ['id' => 2]);

        self::assertSame(['id' => 2], $resolver->connection()->find('user', ['id' => 2]));
    }
}
