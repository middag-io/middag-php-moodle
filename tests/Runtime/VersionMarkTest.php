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

use Middag\Framework\Logging\LogTrace;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The start of a new version leaves one line, which the log of production has
 * with the default logger.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class VersionMarkTest extends KernelTestCase
{
    #[Test]
    public function eachVersionIsSaidOnceAlsoInAnotherProcess(): void
    {
        $lines = $this->start('2026010100');
        self::assertCount(1, $lines);
        self::assertStringContainsString('[middag.warning]', $lines[0]);
        self::assertStringContainsString('2026010100', $lines[0]);

        self::assertSame([], $this->start('2026010100'));
        self::assertCount(1, $this->start('2026020200'));
        self::assertSame([], $this->start('2026020200'));
    }

    #[Test]
    public function aVersionThatNobodyKnowsHasNoMark(): void
    {
        self::assertSame([], $this->start(LogTrace::UNKNOWN));
    }

    #[Test]
    public function aMarkThatCannotBeKeptStopsNothingAndIsNotSaid(): void
    {
        $GLOBALS['__middag_test_set_config_fails'] = true;

        self::assertSame([], $this->start('2026010100'));
        self::assertTrue(PluginAKernel::container()->has(LogTrace::class), 'the plugin started');

        unset($GLOBALS['__middag_test_set_config_fails']);
        self::assertCount(1, $this->start('2026010100'), 'the next start tries again');
    }

    /** The library answers `test` for the environment under that flag. */
    protected function runsWithoutTestFlag(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    private function start(string $version): array
    {
        // As another process: no kernel is ready.
        (new ReflectionProperty(Kernel::class, 'instances'))->setValue(null, []);
        QueueComposition::install(extra: static function (ContainerBuilder $builder) use ($version): void {
            $builder->setParameter(LogTrace::VERSION_PARAMETER, $version);
        }, recordingLogger: false);

        return array_values(array_filter(
            explode("\n", ErrorLogCapture::during(PluginAKernel::init(...))),
            static fn (string $line): bool => str_contains($line, 'version_started'),
        ));
    }
}
