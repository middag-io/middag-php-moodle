<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Moodle\Bus\RecurringCommandRules;
use Middag\Moodle\Bus\ScheduledTaskProjection;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Each form that Moodle's cron cannot express throws
 * `MoodleConfigurationException`, naming the command class, the field, the
 * token and the supported list.
 *
 * @internal
 */
#[CoversClass(ScheduledTaskProjection::class)]
#[CoversClass(RecurringCommandRules::class)]
final class ScheduledTaskProjectionRefusalsTest extends TestCase
{
    /**
     * @param list<string> $attributes
     */
    #[Test]
    #[DataProvider('refused')]
    public function aFormMoodleCannotExpressThrows(array $attributes, string $field, string $token): void
    {
        $task = RecurringFixture::task(...$attributes);

        try {
            ScheduledTaskProjection::row($task);
            self::fail('The declaration must be refused.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            $message = $moodleConfigurationException->getMessage();

            self::assertStringContainsString($task::commandClass(), $message, 'it names the command class');
            self::assertStringContainsString($field, $message, 'it names the field');
            self::assertStringContainsString($token, $message, 'it names the token');

            if ($attributes !== [] && count($attributes) === 1) {
                self::assertStringContainsString('Supported ', $message, 'it lists the supported forms');
            }
        }
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a seconds field' => [["cron: '0 */5 * * * *'"], 'second', '0'];

        yield 'an every macro' => [["cron: '@every 5m'"], 'cron', '@every'];

        yield 'a daily macro' => [["cron: '@daily'"], 'cron', '@daily'];

        yield 'an hourly macro' => [["cron: '@hourly'"], 'cron', '@hourly'];

        yield 'a hash form' => [["cron: '#daily'"], 'cron', '#daily'];

        yield 'a month name' => [["cron: '0 0 1 JAN *'"], 'month', 'JAN'];

        yield 'a day name' => [["cron: '0 0 * * MON'"], 'dayofweek', 'MON'];

        yield 'a question mark' => [["cron: '0 0 ? * *'"], 'day', '?'];

        yield 'last day' => [["cron: '0 0 L * *'"], 'day', 'L'];

        yield 'a weekday of the month' => [["cron: '0 0 15W * *'"], 'day', '15W'];

        yield 'the nth weekday' => [["cron: '0 0 * * 5#2'"], 'dayofweek', '5#2'];

        yield 'a step of zero' => [["cron: '*/0 * * * *'"], 'minute', '*/0'];

        yield 'a minute out of range' => [["cron: '60 * * * *'"], 'minute', '60'];

        yield 'an hour out of range' => [["cron: '0 24 * * *'"], 'hour', '24'];

        yield 'a day of month of zero' => [["cron: '0 0 0 * *'"], 'day', '0'];

        yield 'a month of thirteen' => [["cron: '0 0 1 13 *'"], 'month', '13'];

        yield 'a day of week of eight' => [["cron: '0 0 * * 8'"], 'dayofweek', '8'];

        yield 'a descending range' => [["cron: '0 0 * * 5-1'"], 'dayofweek', '5-1'];

        yield 'a stepped range' => [["cron: '0-30/5 * * * *'"], 'minute', '0-30/5'];

        yield 'too few fields' => [["cron: '* * * *'"], 'cron', '* * * *'];

        yield 'an interval of 90 minutes' => [['every: 5400'], 'every', '5400'];

        yield 'an interval with a start' => [["every: '1 day', from: '2026-01-01'"], 'from', '2026-01-01'];

        yield 'an interval with an end' => [["every: '1 day', until: '2027-01-01'"], 'until', '2027-01-01'];

        yield 'a time zone' => [["cron: '0 3 * * *', timezone: 'America/Sao_Paulo'"], 'timezone', 'America/Sao_Paulo'];

        yield 'a jitter' => [["cron: '0 3 * * *', jitter: 30"], 'jitter', '30'];

        yield 'a redispatch list' => [["cron: '0 3 * * *', transports: 'async'"], 'transports', 'set'];

        yield 'two schedules' => [["cron: '0 3 * * *'", "cron: '0 4 * * *'"], '2 #[RecurringCommand]', ''];

        yield 'no schedule' => [[], '0 #[RecurringCommand]', ''];
    }
}
