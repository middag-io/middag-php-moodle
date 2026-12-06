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
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The log lines of the task reach the PSR-3 logger of the container, and never
 * `MoodleLogger`: with the Moodle logger bound they go to the error log.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
final class AbstractMessengerAdhocTaskLoggerTest extends QueueTestCase
{
    private string $errorLog = '';

    protected function tearDown(): void
    {
        if ($this->errorLog !== '') {
            @unlink($this->errorLog);
        }

        parent::tearDown();
    }

    #[Test]
    public function theLinesReachTheContainerLogger(): void
    {
        $this->craftRaw('SECRET-PAYLOAD')->execute();

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('error', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function theMoodleLoggerNeverGetsALine(): void
    {
        $this->errorLog = tempnam(sys_get_temp_dir(), 'mdl-errlog-') ?: '';
        ini_set('error_log', $this->errorLog);

        QueueComposition::install(recordingLogger: false);

        // MoodleLogger would call debugging(), which is not defined in this run: a line sent to it would fail loudly.
        $this->craftRaw('SECRET-PAYLOAD')->execute();

        $lines = (string) file_get_contents($this->errorLog);

        self::assertStringContainsString('[middag.error]', $lines);
        self::assertStringNotContainsString('SECRET-PAYLOAD', $lines);
        self::assertSame([], RecordingLogger::$records);
    }
}
