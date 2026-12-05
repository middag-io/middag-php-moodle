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
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * What a callback does when its product's boot fails: interface callbacks
 * and observers log one critical line per process and return; every other
 * kind rethrows; any other failure is not handled.
 *
 * @internal
 */
#[CoversClass(HostCallback::class)]
#[CoversClass(KernelBootException::class)]
#[RunTestsInSeparateProcesses]
final class HostCallbackTest extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingLogger::$records = [];
        FixtureComposition::$builders[ProductAKernel::class] = static fn (): never => throw new RuntimeException('broken product');
    }

    #[Test]
    public function anInterfaceCallbackLogsCriticalAndReturnsNeutral(): void
    {
        $result = HostCallback::forInterfaceCallback(
            static fn () => ProductAKernel::get(FixtureGreeter::class)->greet(),
            neutral: false,
            logger: new RecordingLogger(),
        );

        self::assertFalse($result);
        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
        self::assertSame(ProductAKernel::class, RecordingLogger::$records[0]['context']['kernel']);
    }

    #[Test]
    public function anObserverLogsCriticalAndReturns(): void
    {
        HostCallback::forObserver(static function (): void {
            ProductAKernel::get(FixtureGreeter::class);
        }, new RecordingLogger());

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function theCriticalLineIsWrittenOncePerProcess(): void
    {
        $logger = new RecordingLogger();

        HostCallback::forInterfaceCallback(static fn () => ProductAKernel::init(), logger: $logger);
        HostCallback::forObserver(static fn () => ProductAKernel::init(), $logger);
        HostCallback::forInterfaceCallback(static fn (): ContainerInterface => ProductAKernel::container(), neutral: [], logger: $logger);

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame(1, FixtureComposition::$builds[ProductAKernel::class]);
    }

    #[Test]
    public function aTaskAndAPrivacyCallbackRethrow(): void
    {
        // A task and a privacy provider call their product's kernel directly.
        foreach ([static fn (): object => ProductAKernel::get(FixtureGreeter::class), static fn (): ContainerInterface => ProductAKernel::container()] as $callback) {
            try {
                $callback();
                self::fail('The boot exception must propagate.');
            } catch (KernelBootException $exception) {
                self::assertSame(ProductAKernel::class, $exception->kernelClass());
            }
        }

        self::assertSame([], RecordingLogger::$records);
    }

    #[Test]
    public function anExportFactoryRethrows(): void
    {
        $hook = new class {
            /** @var array<string, Closure> */
            public array $definitions = [];

            public function add_definition(string $id, Closure $factory): void
            {
                $this->definitions[$id] = $factory;
            }
        };

        DiBridgeSupport::registerExport('local_producta', FixtureGreeter::class, static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');

        $this->expectException(KernelBootException::class);

        ($hook->definitions[FixtureGreeter::class])();
    }

    #[Test]
    public function anUnlistedCallbackRethrows(): void
    {
        $this->expectException(KernelBootException::class);

        ProductAKernel::dispatch(new stdClass());
    }

    #[Test]
    public function anotherFailureIsNotHandled(): void
    {
        $failure = new RuntimeException('not a boot failure');

        try {
            HostCallback::forInterfaceCallback(static fn (): never => throw $failure, logger: new RecordingLogger());
            self::fail('A failure that is not a boot failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        try {
            HostCallback::forObserver(static fn (): never => throw $failure, new RecordingLogger());
            self::fail('A failure that is not a boot failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertSame([], RecordingLogger::$records);
    }
}
