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

use InvalidArgumentException;
use Middag\Moodle\Logging\MinimumLevelLogger;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * The logger forwards a record from its minimum level up and drops the rest.
 *
 * @internal
 */
#[CoversClass(MinimumLevelLogger::class)]
final class MinimumLevelLoggerTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingLogger::$records = [];
    }

    #[Test]
    public function itDropsWhatIsBelowWarningByDefault(): void
    {
        $logger = new MinimumLevelLogger(new RecordingLogger());

        $logger->debug('debug');
        $logger->info('info');
        $logger->notice('notice');

        self::assertSame([], RecordingLogger::$records);
    }

    #[Test]
    public function itForwardsWarningAndAboveUnchanged(): void
    {
        $logger = new MinimumLevelLogger(new RecordingLogger());

        $logger->warning('warning {id}', ['id' => 7]);
        $logger->error('error');
        $logger->critical('critical');
        $logger->alert('alert');
        $logger->emergency('emergency');

        self::assertSame(
            [LogLevel::WARNING, LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY],
            array_column(RecordingLogger::$records, 'level'),
        );
        self::assertSame('warning {id}', RecordingLogger::$records[0]['message']);
        self::assertSame(['id' => 7], RecordingLogger::$records[0]['context']);
    }

    #[Test]
    public function itHonoursAnotherMinimum(): void
    {
        $logger = new MinimumLevelLogger(new RecordingLogger(), LogLevel::ERROR);

        $logger->warning('warning');
        $logger->error('error');

        self::assertSame([LogLevel::ERROR], array_column(RecordingLogger::$records, 'level'));
    }

    #[Test]
    public function itForwardsALevelOutsidePsr3(): void
    {
        (new MinimumLevelLogger(new RecordingLogger()))->log('custom', 'custom');

        self::assertSame(['custom'], array_column(RecordingLogger::$records, 'level'));
    }

    #[Test]
    public function itDropsEverythingWithoutAnInnerLogger(): void
    {
        $logger = new MinimumLevelLogger(null);
        $logger->critical('critical');

        self::assertSame([], RecordingLogger::$records);
    }

    #[Test]
    public function itRefusesAMinimumOutsidePsr3(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"verbose" is not a PSR-3 log level.');

        new MinimumLevelLogger(new RecordingLogger(), 'verbose');
    }
}
