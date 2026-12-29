<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\LineWriter;
use Middag\Moodle\Logging\OneLine;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\MoodleStartCheck;
use Middag\Moodle\Tests\Architecture\SourceFiles;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

/**
 * Where the container cannot be asked for the filter of the application, the
 * line in the PHP error log hides what the framework hides by itself.
 *
 * @internal
 */
#[CoversClass(OneLine::class)]
#[CoversClass(LineWriter::class)]
#[CoversClass(ErrorLogLogger::class)]
#[CoversClass(AfterCommit::class)]
#[CoversClass(HostCallback::class)]
#[CoversClass(MoodleStartCheck::class)]
#[RunTestsInSeparateProcesses]
final class FilteredWithoutContainerTest extends KernelTestCase
{
    use SourceFiles;

    #[Test]
    #[TestWith(['work after the commit'])]
    #[TestWith(['a callback of Moodle'])]
    #[TestWith(['the status page'])]
    public function aSecretDoesNotReachTheLog(string $where): void
    {
        $failure = new RuntimeException('no answer from https://api.example/v1, password=hunter2');
        FixtureComposition::$builders[PluginBKernel::class] = static fn (): never => throw $failure;

        $logged = ErrorLogCapture::during(static function () use ($where, $failure): void {
            match ($where) {
                'work after the commit' => self::failAfterTheCommit($failure),
                'a callback of Moodle' => HostCallback::forInterfaceCallback(static fn () => PluginBKernel::init()),
                default => (new MoodleStartCheck(PluginBKernel::class))->get_result(),
            };
        });

        self::assertStringContainsString('no answer from', $logged);
        self::assertStringNotContainsString('hunter2', $logged);
    }

    #[Test]
    public function nothingInTheLibraryWritesWithoutAFilter(): void
    {
        $found = [];

        foreach (self::sources() as $path => $code) {
            if (str_contains($code, 'new ErrorLogLogger(')) {
                $found[] = $path;
            }
        }

        self::assertSame([], $found, 'use ErrorLogLogger::filtered(), or Kernel::errorLogger() when there is a container');
    }

    private static function failAfterTheCommit(RuntimeException $failure): void
    {
        $queue = AfterCommit::queue(self::createStub(moodle_database::class));
        $queue->add(static fn (): never => throw $failure);
    }
}
