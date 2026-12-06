<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use Middag\Framework\Shared\Enum\DebugMode;
use Middag\Framework\Shared\Util\Debug;
use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Tests\Support\Fixture\MoodleDiHook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two products in one process: each export resolves through its own kernel,
 * each configure() adds only its component's exports, and an id exported
 * twice keeps the first registration with a trace that names the id and the
 * product that kept it.
 *
 * @internal
 */
#[CoversClass(DiBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class DiBridgeTwoProductsTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingLogger::$records = [];
        $GLOBALS['__middag_test_mtrace'] = [];
        Debug::setRuntime(new RecordingLogger(), static fn (): int => DebugMode::Full->value);
    }

    protected function tearDown(): void
    {
        Debug::resetRuntime();

        parent::tearDown();
    }

    #[Test]
    public function eachExportResolvesThroughItsOwnKernel(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'a.greeter', static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::registerExport('local_productb', 'b.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');
        DiBridgeSupport::configure($hook, 'local_productb');

        self::assertSame('local_producta', $hook->get('a.greeter')->greet());
        self::assertSame('local_productb', $hook->get('b.greeter')->greet());
    }

    #[Test]
    public function noExportReadsAnotherProductsContainer(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_productb', 'b.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_productb');

        $hook->get('b.greeter');

        self::assertArrayNotHasKey(ProductAKernel::class, FixtureComposition::$builds);
        self::assertSame(1, FixtureComposition::$builds[ProductBKernel::class]);
    }

    #[Test]
    public function theSecondConfigureAddsOnlyItsOwn(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'a.greeter', static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::registerExport('local_productb', 'b.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));

        DiBridgeSupport::configure($hook, 'local_producta');
        self::assertSame(['a.greeter'], array_keys($hook->definitions));

        DiBridgeSupport::configure($hook, 'local_productb');
        self::assertSame(['a.greeter', 'b.greeter'], array_keys($hook->definitions));
        self::assertSame(['b.greeter'], DiBridgeSupport::getExportedServiceIds('local_productb'));
    }

    #[Test]
    public function aRepeatedIdIsSkipped(): void
    {
        $first = static fn (): object => ProductAKernel::get(FixtureGreeter::class);
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'a.greeter', $first);
        DiBridgeSupport::registerExport('local_producta', 'a.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');
        DiBridgeSupport::configure($hook, 'local_producta');

        self::assertSame($first, $hook->definitions['a.greeter']);
        self::assertSame(['a.greeter'], DiBridgeSupport::getExportedServiceIds());
    }

    #[Test]
    public function anIdExportedByTwoProductsKeepsTheFirst(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'shared.greeter', static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::registerExport('local_productb', 'shared.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');
        DiBridgeSupport::configure($hook, 'local_productb');

        self::assertSame('local_producta', $hook->get('shared.greeter')->greet());
        self::assertSame(['shared.greeter'], DiBridgeSupport::getExportedServiceIds('local_producta'));
        self::assertSame([], DiBridgeSupport::getExportedServiceIds('local_productb'));
    }

    #[Test]
    public function theCrossProductCollisionNamesTheIdAndTheProductThatKeptIt(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'shared.greeter', static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::registerExport('local_productb', 'shared.greeter', static fn (): object => ProductBKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');
        DiBridgeSupport::configure($hook, 'local_productb');

        // The trace reaches mtrace() inside Moodle, the PSR-3 sink elsewhere.
        $messages = implode("\n", [...array_column(RecordingLogger::$records, 'message'), ...($GLOBALS['__middag_test_mtrace'] ?? [])]);
        self::assertStringContainsString('shared.greeter', $messages);
        self::assertStringContainsString('local_producta already exported it and keeps it', $messages);
    }
}
