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
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAModel;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The shape of a consumer root: every static entry of the plugin's Kernel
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
        $container = PluginAKernel::container();

        PluginAKernel::init();
        self::assertSame($container, PluginAKernel::container());
        self::assertSame($container->get(FixtureGreeter::class), PluginAKernel::get(FixtureGreeter::class));
        self::assertSame(PluginAKernel::get(FixtureGreeter::class), PluginAGreeterFacade::getFacadeRoot());
        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
    }

    #[Test]
    public function theFirstCallBoots(): void
    {
        self::assertSame([], FixtureComposition::$builds);

        self::assertSame('local_plugina', PluginAKernel::get(FixtureGreeter::class)->greet());

        self::assertSame(1, FixtureComposition::$builds[PluginAKernel::class]);
    }

    #[Test]
    public function theSlotsAreBoundBeforeModuleBoot(): void
    {
        $seen = [];
        FixtureComposition::$modules[PluginAKernel::class] = [
            new FixtureModule(static function (string $step) use (&$seen): void {
                $seen[$step] = [
                    'facade' => PluginAGreeterFacade::getFacadeRoot()->greet(),
                    'dispatcher' => PluginAModel::getEventDispatcher() instanceof EventDispatcherInterface,
                ];
            }),
        ];

        PluginAKernel::init();

        self::assertSame(['facade' => 'local_plugina', 'dispatcher' => true], $seen['register']);
        self::assertSame(['facade' => 'local_plugina', 'dispatcher' => true], $seen['boot']);
    }

    #[Test]
    public function theBootBindsMoodlesDatabaseOnTheModelBase(): void
    {
        global $DB;
        $DB = null;

        // The boot needs no $DB: the connection is a lazy proxy.
        PluginAKernel::init();

        $resolver = PluginAModel::getConnectionResolver();
        self::assertNotNull($resolver);
        self::assertInstanceOf(ConnectionAdapterInterface::class, $resolver->connection());

        $DB = $this->createMock(moodle_database::class);
        $DB->expects(self::once())->method('get_record')->with('local_plugina_items', ['id' => 2])->willReturn((object) ['id' => 2]);

        self::assertSame(['id' => 2], $resolver->connection()->find('items', ['id' => 2]));
    }
}
