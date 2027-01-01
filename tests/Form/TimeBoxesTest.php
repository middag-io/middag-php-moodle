<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Form;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Middag\Framework\Form\FieldFactory;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\TimeBoxes;
use Middag\Ui\Shared\Enum\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the boxes of a field of time say, for a person in New York. The same
 * boxes are sent to a real Moodle in `tests/Integration/EveryFieldTest`.
 *
 * @internal
 */
#[CoversClass(TimeBoxes::class)]
final class TimeBoxesTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_user_tz'] = 'America/New_York';
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_user_tz']);
    }

    /**
     * @param array<string, mixed> $boxes
     */
    #[Test]
    #[DataProvider('boxes')]
    public function theBoxesAreOneValue(FieldType $type, array $boxes, mixed $value): void
    {
        self::assertSame($value, TimeBoxes::read($type, $boxes));
    }

    /**
     * @return iterable<string, array{FieldType, array<string, mixed>, mixed}>
     */
    public static function boxes(): iterable
    {
        $day = ['day' => '9', 'month' => '3', 'year' => '2027'];

        yield 'a date' => [FieldType::Date, $day, '2027-03-09'];

        yield 'a day that the month does not have' => [FieldType::Date, ['day' => '31', 'month' => '2'] + $day, '2027-02-31'];

        yield 'a date with a box that is missing' => [FieldType::Date, ['day' => '9', 'year' => '2027'], ['day' => '9', 'year' => '2027']];

        yield 'a date with words' => [FieldType::Date, ['day' => 'x'] + $day, ['day' => 'x'] + $day];

        yield 'winter' => [FieldType::DateTime, ['hour' => '14', 'minute' => '5'] + $day, '2027-03-09T14:05-05:00'];

        yield 'summer' => [FieldType::DateTime, ['hour' => '14', 'minute' => '5', 'month' => '7'] + $day, '2027-07-09T14:05-04:00'];

        yield 'an hour that the clock skips' => [FieldType::DateTime, ['day' => '14', 'hour' => '2', 'minute' => '30'] + $day, '2027-03-14T02:30 America/New_York'];

        yield 'the first of an hour that comes twice' => [FieldType::DateTime, ['day' => '7', 'month' => '11', 'hour' => '1', 'minute' => '30'] + $day, '2027-11-07T01:30-04:00'];

        yield 'seconds' => [FieldType::Duration, ['number' => '90', 'timeunit' => '1'], 90];

        yield 'half of an hour and a half' => [FieldType::Duration, ['number' => '0.75', 'timeunit' => '3600'], 2700];

        yield 'no time is a value' => [FieldType::Duration, ['number' => '0', 'timeunit' => '60'], 0];

        yield 'less than nothing, which the form refuses' => [FieldType::Duration, ['number' => '-2', 'timeunit' => '60'], -120];

        yield 'an empty box' => [FieldType::Duration, ['number' => ' ', 'timeunit' => '60'], null];

        yield 'a duration with words' => [FieldType::Duration, ['number' => 'two', 'timeunit' => '60'], ['number' => 'two', 'timeunit' => '60']];

        yield 'a duration too long for a number' => [FieldType::Duration, ['number' => '9e30', 'timeunit' => '60'], ['number' => '9e30', 'timeunit' => '60']];
    }

    #[Test]
    public function aDayOfAnotherCalendarIsTheDayOfOurs(): void
    {
        // The Buddhist year is 543 ahead.
        $GLOBALS['__middag_test_calendar'] = static fn (int $year, int $month, int $day, int $hour, int $minute): array => ['year' => $year - 543, 'month' => $month, 'day' => $day, 'hour' => $hour, 'minute' => $minute];
        $boxes = ['day' => '9', 'month' => '3', 'year' => '2570', 'hour' => '14', 'minute' => '5'];

        try {
            self::assertSame('2027-03-09', TimeBoxes::read(FieldType::Date, $boxes));
            self::assertSame('2027-03-09T14:05-05:00', TimeBoxes::read(FieldType::DateTime, $boxes));
        } finally {
            unset($GLOBALS['__middag_test_calendar']);
        }
    }

    #[Test]
    #[DataProvider('values')]
    public function theValueOfARecordIsInTheBoxes(FieldType $type, mixed $value, mixed $shown): void
    {
        self::assertSame($shown, TimeBoxes::show($type, $value, new DateTimeZone('UTC')));
    }

    /**
     * @return iterable<string, array{FieldType, mixed, mixed}>
     */
    public static function values(): iterable
    {
        $start = (new DateTimeImmutable('2027-03-09T00:00-05:00'))->getTimestamp();

        yield 'a day is the same day for the person' => [FieldType::Date, '2027-03-09', $start];

        yield 'the day of a date with its time' => [FieldType::Date, '2027-03-09T23:30:00+00:00', $start];

        yield 'the day of an object' => [FieldType::Date, new DateTimeImmutable('2027-03-09T23:30+00:00'), $start];

        yield 'a moment with an offset' => [FieldType::DateTime, '2027-03-09T14:05-05:00', $start + 50700];

        yield 'a moment in the zone of the form' => [FieldType::DateTime, '2027-03-09T19:05', $start + 50700];

        yield 'an object' => [FieldType::DateTime, new DateTimeImmutable('2027-03-09T19:05+00:00'), $start + 50700];

        yield 'the seconds of Moodle' => [FieldType::DateTime, $start, $start];

        yield 'the first second of 1970' => [FieldType::DateTime, '1970-01-01T00:00Z', 1];

        yield 'the same, from Moodle' => [FieldType::Date, 0, 1];

        yield 'no date' => [FieldType::Date, null, null];

        yield 'nothing written' => [FieldType::DateTime, '', null];

        yield 'a moment as a database gives it' => [FieldType::DateTime, '2027-03-09 19:05:00', $start + 50700];

        yield 'the same, with a fraction and the short offset' => [FieldType::DateTime, '2027-03-09 14:05:00.5-05', $start + 50700];

        yield 'the day of it' => [FieldType::Date, '2027-03-09 23:30:00', $start];

        yield 'a duration' => [FieldType::Duration, 7200, 7200];

        yield 'no time, which is a value' => [FieldType::Duration, 0, ['number' => 0, 'timeunit' => 60, 'enabled' => 1]];

        yield 'no duration' => [FieldType::Duration, null, null];
    }

    #[Test]
    #[DataProvider('unreadable')]
    public function aValueThatCannotBeReadIsAnErrorAndNotAnEmptyField(FieldType $type, mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        TimeBoxes::show($type, $value, new DateTimeZone('America/New_York'));
    }

    /**
     * @return iterable<string, array{FieldType, mixed}>
     */
    public static function unreadable(): iterable
    {
        yield 'words' => [FieldType::DateTime, 'tomorrow'];

        yield 'slashes' => [FieldType::Date, '09/03/2027'];

        yield 'a date and something else' => [FieldType::Date, '2027-03-09x'];

        yield 'a day that does not exist' => [FieldType::Date, '2027-02-31 10:00:00'];

        yield 'a list' => [FieldType::Date, ['x']];

        yield 'an hour that the clock skips' => [FieldType::DateTime, '2027-03-14 02:30:00'];

        yield 'a duration in words' => [FieldType::Duration, 'abc'];
    }

    /**
     * @param array{options: array<string, int>, alone: null|int} $years
     */
    #[Test]
    #[DataProvider('years')]
    public function theYearOfTheRecordIsInTheList(FieldType $type, string $value, array $years): void
    {
        self::assertSame($years, TimeBoxes::years($type, TimeBoxes::show($type, $value, new DateTimeZone('UTC'))));
    }

    /**
     * @return iterable<string, array{FieldType, string, array{options: array<string, int>, alone: null|int}}>
     */
    public static function years(): iterable
    {
        $none = ['options' => [], 'alone' => null];

        yield 'the first one of Moodle' => [FieldType::Date, '1900-01-01', $none];

        yield 'the last one of Moodle' => [FieldType::Date, '2050-12-31', $none];

        yield 'one before' => [FieldType::Date, '1899-12-31', ['options' => ['startyear' => 1899], 'alone' => null]];

        yield 'one after' => [FieldType::Date, '2060-01-01', ['options' => ['stopyear' => 2060], 'alone' => null]];

        yield 'the year for the person, and not in UTC' => [FieldType::DateTime, '2051-01-01T02:00Z', $none];

        yield 'the last one that is near' => [FieldType::Date, '2250-01-01', ['options' => ['stopyear' => 2250], 'alone' => null]];

        yield 'far ahead' => [FieldType::Date, '9999-12-31', ['options' => [], 'alone' => 9999]];

        yield 'far behind' => [FieldType::Date, '1000-01-01', ['options' => [], 'alone' => 1000]];

        yield 'a duration' => [FieldType::Duration, '99999999999', $none];

        yield 'no date' => [FieldType::Date, '', $none];
    }

    #[Test]
    public function aTimeWithNoOffsetIsInTheZoneThatThePluginGives(): void
    {
        $zones = self::createStub(InputTimeZoneProviderInterface::class);
        $zones->method('inputTimeZone')->willReturn(new DateTimeZone('Asia/Tokyo'));
        $mapper = new MformFieldMapper(zones: $zones);
        $moment = (new DateTimeImmutable('2027-03-09T14:35+09:00'))->getTimestamp();

        self::assertSame($moment, $mapper->time(FieldType::DateTime, 'starts_at', '2027-03-09T14:35'));
        self::assertSame($moment, $mapper->map(FieldFactory::datetime('starts_at')->default('2027-03-09T14:35')->toDefinition())->default);
    }

    #[Test]
    public function theMessageNamesTheFieldAndNotTheValue(): void
    {
        $mapper = new MformFieldMapper();

        try {
            $mapper->time(FieldType::Date, 'starts_on', '09/03/2027');
            self::fail('it was read');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('"starts_on"', $error->getMessage());
            self::assertStringContainsString('"2027-03-09"', $error->getMessage());
            self::assertStringNotContainsString('09/03/2027', $error->getMessage());
        }

        self::assertNull($mapper->time(FieldType::Date, 'starts_on', '09/03/2027', true), 'what a person sent is shown again by Moodle');
    }
}
