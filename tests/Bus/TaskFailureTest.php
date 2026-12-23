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

use Middag\Moodle\Bus\TaskFailure;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;
use Stringable;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * The detail that a failed task leaves in the log.
 *
 * @internal
 */
#[CoversClass(TaskFailure::class)]
final class TaskFailureTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingLogger::$records = [];
    }

    #[Test]
    public function everyExceptionIsInTheRecordWithItsPreviousOnes(): void
    {
        $failure = new HandlerFailedException(new Envelope(new stdClass()), [
            new RuntimeException('first failed', 0, new RuntimeException('the reason of the first')),
            new RuntimeException('second failed'),
        ]);

        $reference = TaskFailure::record(new RecordingLogger(), LogLevel::ERROR, 'The task failed.', $failure);

        self::assertCount(1, RecordingLogger::$records);
        ['level' => $level, 'message' => $message] = RecordingLogger::$records[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertStringStartsWith('The task failed. Reference ' . $reference . ".\n", $message);

        foreach (['first failed', 'the reason of the first', 'second failed', '#0 '] as $part) {
            self::assertStringContainsString($part, $message);
        }
    }

    #[Test]
    public function theAnswerOfTheDatabaseIsKeptAndItsSqlIsNot(): void
    {
        $failure = new class('Error writing to database') extends RuntimeException {
            public string $error = 'Table is full';

            public string $debuginfo = 'INSERT INTO queue VALUES (the payload)';
        };

        TaskFailure::record(new RecordingLogger(), LogLevel::ERROR, 'The task failed.', $failure);

        self::assertStringContainsString('Error writing to database (Table is full)', RecordingLogger::$records[0]['message']);
        self::assertStringNotContainsString('payload', RecordingLogger::$records[0]['message']);
    }

    #[Test]
    public function aLoggerThatFailsDoesNotReplaceTheFailureOfTheTask(): void
    {
        $logger = new class extends AbstractLogger {
            public function log($level, string|Stringable $message, array $context = []): void
            {
                throw new RuntimeException('the disk is full');
            }
        };

        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/D', TaskFailure::record($logger, LogLevel::ERROR, 'The task failed.', new RuntimeException('x')));
    }
}
