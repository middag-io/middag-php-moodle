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
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every supported token builds a row whose next scheduled time Moodle computes:
 * each field of the row expands, by the token rules of Moodle's cron evaluator
 * (`scheduled_task::eval_cron_field()`), to a non-empty list of values inside
 * the field's range.
 *
 * @internal
 */
#[CoversClass(RecurringCommandRules::class)]
#[CoversClass(ScheduledTaskProjection::class)]
final class ScheduledTaskProjectionSupportedTokensTest extends TestCase
{
    private const array BOUNDS = ['minute' => [0, 59], 'hour' => [0, 23], 'day' => [1, 31], 'month' => [1, 12], 'dayofweek' => [0, 7]];

    #[Test]
    #[DataProvider('expressions')]
    public function everySupportedTokenBuildsARowMoodleCanEvaluate(string $expression): void
    {
        $task = RecurringFixture::task("cron: '" . $expression . "'");

        $row = ScheduledTaskProjection::row($task);

        foreach (self::BOUNDS as $field => [$min, $max]) {
            self::assertNotSame([], $this->expand($row[$field], $min, $max), sprintf('The field %s of "%s" has no value Moodle can fire on.', $field, $expression));
        }

        self::assertSame($expression, implode(' ', [$row['minute'], $row['hour'], $row['day'], $row['month'], $row['dayofweek']]), 'the fields are carried as written');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function expressions(): iterable
    {
        yield 'every minute' => ['* * * * *'];

        yield 'a step' => ['*/15 * * * *'];

        yield 'single values' => ['5 4 3 2 1'];

        yield 'a range' => ['0-30 8-18 * * 1-5'];

        yield 'a list' => ['0,15,30,45 * * * *'];

        yield 'a list of values and ranges' => ['0,10-20,45 1,3-5 1,15,28-31 1-3,12 0,6'];

        yield 'sunday as zero' => ['0 0 * * 0'];

        yield 'sunday as seven' => ['0 0 * * 7'];

        yield 'the upper bounds' => ['59 23 31 12 7'];

        yield 'the lower bounds' => ['0 0 1 1 0'];

        yield 'a step of one' => ['*/1 */1 */1 */1 */1'];
    }

    #[Test]
    public function aScheduleNameOtherThanDefaultIsAccepted(): void
    {
        $fields = RecurringCommandRules::fields('X', new RecurringCommand(cron: '0 1 * * *', schedule: 'reports'));

        self::assertSame('1', $fields['hour']);
    }

    /**
     * The token rules of Moodle's evaluator, in the shape the adapter relies on.
     *
     * @return list<int>
     */
    private function expand(string $field, int $min, int $max): array
    {
        $values = [];

        foreach (explode(',', $field) as $part) {
            if ($part === '*') {
                $values = [...$values, ...range($min, $max)];
            } elseif (preg_match('/^\*\/(\d+)$/', $part, $step) === 1) {
                $values = [...$values, ...range($min, $max, (int) $step[1])];
            } elseif (preg_match('/^(\d+)-(\d+)$/', $part, $range) === 1) {
                $values = [...$values, ...range((int) $range[1], (int) $range[2])];
            } elseif (ctype_digit($part)) {
                $values[] = (int) $part;
            }
        }

        return array_values(array_filter($values, static fn (int $value): bool => $value >= $min && $value <= $max));
    }
}
