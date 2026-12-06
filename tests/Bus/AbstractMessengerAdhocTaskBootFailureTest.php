<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Tests\Bus\Fixture\FailingBootTask;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A boot that fails propagates before anything is decoded or acked, the task
 * base writes one `critical` line without the container, and the failed boot is
 * remembered for the process.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
final class AbstractMessengerAdhocTaskBootFailureTest extends KernelTestCase
{
    private string $errorLog;

    protected function setUp(): void
    {
        parent::setUp();

        ProductBKernel::resetAll();
        QueuedCommandHandler::reset();
        RecordingLogger::$records = [];

        $this->errorLog = tempnam(sys_get_temp_dir(), 'mdl-errlog-') ?: '';
        ini_set('error_log', $this->errorLog);

        FixtureComposition::$builders[ProductBKernel::class] = static function (): ContainerBuilder {
            throw new RuntimeException('the container cannot be built');
        };
    }

    protected function tearDown(): void
    {
        ProductBKernel::resetAll();
        @unlink($this->errorLog);

        parent::tearDown();
    }

    #[Test]
    public function aBootFailureRethrowsBeforeDecoding(): void
    {
        $task = new FailingBootTask();
        // Not an envelope: the task must not look at it.
        $task->set_custom_data_as_string('not even json');
        $task->set_id(4);

        try {
            $task->execute();
            self::fail('A task whose product cannot boot must rethrow.');
        } catch (KernelBootException $kernelBootException) {
            self::assertFalse($kernelBootException->isRepeat());
        }

        self::assertSame([], QueuedCommandHandler::$handled);
        self::assertStringNotContainsString('[middag.error]', $this->lines());
    }

    #[Test]
    public function theCriticalLineNeedsNoContainer(): void
    {
        $task = new FailingBootTask();
        $task->set_id(4);

        try {
            $task->execute();
        } catch (KernelBootException) {
        }

        $lines = array_values(array_filter(explode("\n", $this->lines()), static fn (string $line): bool => str_contains($line, '[middag.critical]')));

        self::assertCount(1, $lines);
        self::assertStringContainsString('adhoc task 4', $lines[0]);
        self::assertStringContainsString(KernelBootException::class, $lines[0]);
        self::assertStringContainsString(RuntimeException::class, $lines[0]);
        self::assertStringNotContainsString('cannot be built', $lines[0], 'the message of the cause stays out of the line');
        self::assertSame([], RecordingLogger::$records, 'no container logger was involved');
    }

    #[Test]
    public function aFailedBootIsTriedOncePerProcess(): void
    {
        foreach ([4, 5] as $id) {
            $task = new FailingBootTask();
            $task->set_id($id);

            try {
                $task->execute();
                self::fail('The task must rethrow.');
            } catch (KernelBootException $exception) {
                self::assertSame($id === 5, $exception->isRepeat(), 'the second task meets the remembered failure');
            }
        }

        self::assertSame(1, FixtureComposition::$builds[ProductBKernel::class] ?? 0, 'the builder ran once');
        self::assertSame(1, substr_count($this->lines(), '[middag.critical]'), 'the line is written once per process');
    }

    private function lines(): string
    {
        return (string) file_get_contents($this->errorLog);
    }
}
