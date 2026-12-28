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

use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Container\MoodleCheckingPass;
use Middag\Moodle\Runtime\Container\MoodleLeftOutPass;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes\DevOnlyService;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Throwable;

/**
 * The start tells every error at once, and what production leaves out.
 *
 * @internal
 */
#[CoversClass(MoodleCheckingPass::class)]
#[CoversClass(MoodleLeftOutPass::class)]
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class StartTellsEverythingTest extends KernelTestCase
{
    #[Test]
    public function theErrorsOfTheAdapterComeWithTheOnesOfTheFramework(): void
    {
        try {
            FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder): void {
                $builder->register('one', stdClass::class)->addTag('scheduler.task', ['trigger' => '* * * * *', 'schedule' => 'default']);
                $builder->register('two', stdClass::class)->setPublic(true)->setArguments([new Reference('missing_a')]);
                $builder->register('three', stdClass::class)->setPublic(true)->setArguments([new Reference('missing_b')]);
            });
            self::fail('The compile must fail.');
        } catch (Throwable $throwable) {
            self::assertStringContainsString('has 3 errors', $throwable->getMessage());

            foreach (['scheduler.task', 'missing_a', 'missing_b'] as $part) {
                self::assertStringContainsString($part, $throwable->getMessage());
            }

            self::assertInstanceOf(MoodleConfigurationException::class, $throwable->getPrevious());
        }
    }

    #[Test]
    public function theBootThatCompilesNamesWhatProductionLeftOut(): void
    {
        $this->bootIn('prod');

        self::assertSame([DevOnlyService::class], $this->leftOut());
    }

    #[Test]
    public function nothingIsSaidInDevelopment(): void
    {
        $this->bootIn('dev');

        self::assertSame([], $this->leftOut());
    }

    /** The library answers `test` for the environment under that flag. */
    protected function runsWithoutTestFlag(): bool
    {
        return true;
    }

    private function bootIn(string $environment): void
    {
        putenv('MIDDAG_ENV=' . $environment);
        RecordingLogger::$records = [];

        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            ServiceDiscovery::register($builder, __DIR__ . '/Fixture/Discovery', 'Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes', sourceDirectory: 'classes');
        });

        PluginAKernel::init();
    }

    /**
     * @return list<string>
     */
    private function leftOut(): array
    {
        return array_values(array_map(
            static fn (array $record): string => (string) $record['context']['classes'],
            array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === 'warning' && isset($record['context']['classes'])),
        ));
    }
}
