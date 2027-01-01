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

use Closure;
use local_other\OtherPluginModule;
use Middag\Framework\Kernel\Bootstrap\BootIsolateFailurePolicy;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Contract\BootFailurePolicyInterface;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Middag\Framework\Observability\Contract\ErrorReporterInterface;
use Middag\Framework\Observability\NullErrorReporter;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\DumpDirectory;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureModule;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\SwitchModule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

require_once __DIR__ . '/../fixtures/local_other/OtherPluginModule.php';

/**
 * A module of another plugin that fails is left out; one of the plugin stops it.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[CoversClass(MoodleHostEntryPass::class)]
#[RunTestsInSeparateProcesses]
final class ModuleFailureTest extends KernelTestCase
{
    private static int $asked = 0;

    /** @var list<string> */
    private array $ran = [];

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_component_dirs'] = ['local_other' => '/var/www/moodle/local/other'];
        RecordingLogger::$records = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_component_dirs']);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('steps')]
    public function aModuleOfAnotherPluginIsLeftOut(string $step): void
    {
        $this->install([
            new OtherPluginModule('shop', $this->record('shop', $step)),
            new OtherPluginModule('shop_report', $this->record('shop_report'), ['shop']),
            new FixtureModule($this->record('ours')),
        ]);

        // In boot() the line about the one that needs it goes to the error log of PHP.
        ErrorLogCapture::during(PluginAKernel::init(...));

        self::assertContains('ours.boot', $this->ran);
        self::assertNotContains('shop_report.boot', $this->ran, 'it needs the one that failed');
        $line = RecordingLogger::$records[0];
        self::assertSame('critical', $line['level']);
        self::assertSame(['shop', 'third party'], [$line['context']['module'], $line['context']['owner']]);
    }

    #[Test]
    #[DataProvider('steps')]
    public function aModuleOfThePluginStopsIt(string $step): void
    {
        $this->install([new FixtureModule($this->record('ours', $step))]);

        try {
            PluginAKernel::init();
            self::fail('The plugin must not start.');
        } catch (KernelBootException $kernelBootException) {
            self::assertSame('ours broke', $kernelBootException->getPrevious()?->getMessage());
        }

        self::assertSame('application', RecordingLogger::$records[0]['context']['owner']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function steps(): iterable
    {
        yield 'in register()' => ['register'];

        yield 'in boot()' => ['boot'];
    }

    #[Test]
    public function aModuleThatIsOffDoesNotStartAndTheLogSaysWhyOnce(): void
    {
        $this->install([
            new SwitchModule('stock_report', $this->record('stock_report'), needs: ['stock']),
            new SwitchModule('stock', $this->record('stock'), needs: ['shop']),
            new SwitchModule('shop', $this->record('shop'), why: 'no currency was chosen'),
            new SwitchModule('silent', $this->record('silent'), why: ''),
            new FixtureModule($this->record('ours')),
        ]);

        PluginAKernel::init();

        self::assertSame(['ours.register', 'ours.boot'], $this->ran);
        $lines = array_values(array_filter(RecordingLogger::$records, static fn (array $line): bool => str_contains((string) $line['message'], 'Modules that are off')));
        self::assertCount(1, $lines);
        self::assertSame('warning', $lines[0]['level']);
        self::assertSame(
            'shop (no currency was chosen); silent (its isEnabled() answers false); stock (it needs "shop", which is off); stock_report (it needs "stock", which is off)',
            $lines[0]['context']['modules'],
        );
    }

    /** A start from the dump asks each module again, and does not say again which are off. */
    #[Test]
    public function aStartFromTheDumpDoesNotSayAgainWhichAreOff(): void
    {
        $directory = DumpDirectory::create();
        FixtureComposition::startFromTheDump(PluginAKernel::class, 'local_plugina', $directory, static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, RecordingLogger::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        FixtureComposition::$modules[PluginAKernel::class] = [
            new SwitchModule('shop', $this->record('shop'), why: 'no currency was chosen'),
            new FixtureModule($this->record('ours')),
        ];

        try {
            PluginAKernel::init();
        } finally {
            DumpDirectory::remove($directory);
        }

        self::assertSame(['ours.register', 'ours.boot'], $this->ran);
        self::assertSame([], array_filter(RecordingLogger::$records, static fn (array $line): bool => str_contains((string) $line['message'], 'Modules that are off')));
    }

    #[Test]
    public function aModuleThatNeedsOneThatIsNotListedFails(): void
    {
        $this->install([
            new OtherPluginModule('shop_report', $this->record('shop_report'), ['shop']),
            new FixtureModule($this->record('ours')),
        ]);

        PluginAKernel::init();

        self::assertSame(['ours.register', 'ours.boot'], $this->ran);
        self::assertStringContainsString('The module "shop_report" depends on "shop", which no listed module provides.', (string) RecordingLogger::$records[0]['context']['message']);
    }

    #[Test]
    public function aModuleThatCannotSayIfItIsOnFailsAsInRegister(): void
    {
        $this->install([
            new OtherPluginModule('shop', $this->record('shop'), enabled: static fn (): bool => throw new RuntimeException('shop broke')),
            new OtherPluginModule('shop_report', $this->record('shop_report'), ['shop']),
            new FixtureModule($this->record('ours')),
        ]);

        PluginAKernel::init();

        self::assertSame(['ours.register', 'ours.boot'], $this->ran);
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
    }

    /** The library then says in the log when the reports of errors go nowhere. */
    #[Test]
    public function theStartLooksAtTheToolOfErrorsOnce(): void
    {
        $this->install([new FixtureModule($this->record('ours'))], static function (ContainerBuilder $builder): void {
            $builder->register(ErrorReporterInterface::class, NullErrorReporter::class)->setFactory([self::class, 'reporter']);
        });

        PluginAKernel::init();
        PluginAKernel::init();

        self::assertSame(1, self::$asked);
    }

    public static function reporter(): NullErrorReporter
    {
        ++self::$asked;

        return new NullErrorReporter();
    }

    #[Test]
    #[DataProvider('bindings')]
    public function theChoiceOfThePluginWins(bool $alias): void
    {
        $this->install([new FixtureModule($this->record('ours', 'boot'))], static function (ContainerBuilder $builder) use ($alias): void {
            $builder->register($alias ? BootIsolateFailurePolicy::class : BootFailurePolicyInterface::class, BootIsolateFailurePolicy::class)
                ->setArgument('$isolateOurs', true);

            if ($alias) {
                $builder->setAlias(BootFailurePolicyInterface::class, BootIsolateFailurePolicy::class);
            }
        });

        PluginAKernel::init();

        self::assertSame(['ours.register', 'ours.boot'], $this->ran);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function bindings(): iterable
    {
        yield 'bound under the interface' => [false];

        yield 'bound as an alias' => [true];
    }

    /**
     * @param list<ModuleInterface>                $modules
     * @param null|Closure(ContainerBuilder): void $extra
     */
    private function install(array $modules, ?Closure $extra = null): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', $extra);
        FixtureComposition::$modules[PluginAKernel::class] = $modules;
    }

    /**
     * @return Closure(string): void
     */
    private function record(string $name, ?string $failsIn = null): Closure
    {
        return function (string $step) use ($name, $failsIn): void {
            $this->ran[] = $name . '.' . $step;

            if ($step === $failsIn) {
                throw new RuntimeException($name . ' broke');
            }
        };
    }
}
