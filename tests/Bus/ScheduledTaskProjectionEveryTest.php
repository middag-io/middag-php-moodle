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

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Moodle\Bus\RecurringCommandRules;
use Middag\Moodle\Bus\ScheduledTaskProjection;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * An `every:` interval becomes clock fields when Moodle's cron can fire it at
 * even gaps (minutes that divide an hour, hours that divide a day, a day, a
 * week), and is refused with the reason otherwise.
 *
 * @internal
 */
#[CoversClass(RecurringCommandRules::class)]
#[CoversClass(ScheduledTaskProjection::class)]
final class ScheduledTaskProjectionEveryTest extends TestCase
{
    #[Test]
    #[DataProvider('exact')]
    public function anExactIntervalBecomesClockFields(int|string $every, string $expected, int $gap): void
    {
        $task = RecurringFixture::task(is_int($every) ? 'every: ' . $every : "every: '" . $every . "'");

        $row = ScheduledTaskProjection::row($task);
        $fields = [$row['minute'], $row['hour'], $row['day'], $row['month'], $row['dayofweek']];

        self::assertSame($expected, implode(' ', $fields));
        self::assertSame([$gap], $this->gapsOverTwoWeeks($fields), 'the row fires at even gaps of the interval');
    }

    /**
     * @return iterable<string, array{int|string, string, int}>
     */
    public static function exact(): iterable
    {
        yield 'one minute in seconds' => [60, '* * * * *', 60];

        yield 'five minutes as a numeric string' => ['300', '*/5 * * * *', 300];

        yield 'fifteen minutes, relative' => ['15 minutes', '*/15 * * * *', 900];

        yield 'thirty minutes, ISO' => ['PT30M', '*/30 * * * *', 1800];

        yield 'one hour' => ['1 hour', '0 * * * *', 3600];

        yield 'sixty minutes is one hour' => ['60 minutes', '0 * * * *', 3600];

        yield 'two hours, ISO' => ['PT2H', '0 */2 * * *', 7200];

        yield 'six hours' => ['6 hours', '0 */6 * * *', 21600];

        yield 'twelve hours' => [43200, '0 */12 * * *', 43200];

        yield 'one day' => ['1 day', '0 0 * * *', 86400];

        yield 'one day, ISO' => ['P1D', '0 0 * * *', 86400];

        yield 'twenty-four hours' => ['PT24H', '0 0 * * *', 86400];

        yield 'one week' => ['1 week', '0 0 * * 0', 604800];

        yield 'one week, ISO weeks' => ['P1W', '0 0 * * 0', 604800];

        yield 'seven days' => ['7 days', '0 0 * * 0', 604800];

        yield 'upper case unit' => ['1 Day', '0 0 * * *', 86400];
    }

    #[Test]
    #[DataProvider('inexact')]
    public function anIntervalTheClockCannotSayIsRefusedWithTheReason(int|string $every, string $reason): void
    {
        $task = RecurringFixture::task(is_int($every) ? 'every: ' . $every : "every: '" . $every . "'");

        try {
            ScheduledTaskProjection::row($task);
            self::fail('The interval must be refused.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            $message = $moodleConfigurationException->getMessage();

            self::assertStringContainsString($task::commandClass(), $message, 'it names the command class');
            self::assertStringContainsString('every "' . $every . '"', $message, 'it names the token');
            self::assertStringContainsString($reason, $message, 'it says why');
            self::assertStringContainsString('Supported intervals', $message, 'it lists what is supported');
        }
    }

    /**
     * @return iterable<string, array{int|string, string}>
     */
    public static function inexact(): iterable
    {
        yield 'ninety minutes' => [5400, 'uneven gaps'];

        yield 'forty-five minutes' => ['45 minutes', 'uneven gaps'];

        yield 'five hours' => ['5 hours', 'uneven gaps'];

        yield 'two days' => ['2 days', 'uneven gaps'];

        yield 'two weeks' => ['P2W', 'uneven gaps'];

        yield 'seconds' => [30, 'whole minutes'];

        yield 'ninety seconds' => ['90 seconds', 'whole minutes'];

        yield 'zero' => [0, 'longer than zero'];

        yield 'a month' => ['1 month', 'no fixed length'];

        yield 'a year, ISO' => ['P1Y', 'no fixed length'];

        yield 'a month, ISO' => ['P1M', 'no fixed length'];

        yield 'a weekday' => ['next monday', 'no fixed length'];

        yield 'an empty ISO duration' => ['P', 'does not parse'];

        yield 'a negative number' => ['-60', 'no fixed length'];

        yield 'a fraction' => ['1.5 hours', 'no fixed length'];
    }

    #[Test]
    public function theRulesProjectTheDeclarationWithoutATask(): void
    {
        self::assertSame(
            ['minute' => '*/10', 'hour' => '*', 'day' => '*', 'month' => '*', 'dayofweek' => '*'],
            RecurringCommandRules::fields('X', new RecurringCommand(every: '10 minutes')),
        );
    }

    /**
     * The distinct gaps, in seconds, between the firings of the five fields
     * over two weeks from a Sunday midnight, by the token rules of Moodle's
     * evaluator (`*` and `*`/n from the field's lower bound, integers).
     *
     * @param list<string> $fields
     *
     * @return list<int>
     */
    private function gapsOverTwoWeeks(array $fields): array
    {
        [$minute, $hour, , , $dayofweek] = $fields;
        $minutes = $this->expand($minute, 0, 59);
        $hours = $this->expand($hour, 0, 23);
        $days = array_map(static fn (int $day): int => $day % 7, $this->expand($dayofweek, 0, 6));
        $firings = [];

        for ($day = 0; $day < 14; ++$day) {
            if (!in_array($day % 7, $days, true)) {
                continue;
            }

            foreach ($hours as $h) {
                foreach ($minutes as $m) {
                    $firings[] = $day * 86400 + $h * 3600 + $m * 60;
                }
            }
        }

        $gaps = [];

        for ($i = 1, $n = count($firings); $i < $n; ++$i) {
            $gaps[$firings[$i] - $firings[$i - 1]] = true;
        }

        return array_keys($gaps);
    }

    /**
     * @return list<int>
     */
    private function expand(string $field, int $min, int $max): array
    {
        if ($field === '*') {
            return range($min, $max);
        }

        if (preg_match('/^\*\/(\d+)$/', $field, $step) === 1) {
            return range($min, $max, (int) $step[1]);
        }

        return [(int) $field];
    }
}
