<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Form;

use core_calendar\type_factory;
use core_date;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Middag\Framework\Shared\Date\IsoDateGrammar;
use Middag\Ui\Shared\Enum\FieldType;

/**
 * A date, a date with its time and a duration, between the boxes that Moodle
 * draws and the one value that a form of the framework reads.
 *
 * What the boxes say is in the time zone and in the calendar of the person, as
 * everything that Moodle shows. A date goes as `2027-03-09`. A date with its time
 * takes the offset of that zone (`2027-03-09T14:35-03:00`), so it is the same
 * moment whatever zone the plugin reads the ones without an offset in. A
 * duration goes in seconds.
 *
 * @internal
 */
final class TimeBoxes
{
    private const array TYPES = [FieldType::Date, FieldType::DateTime, FieldType::Duration];

    public static function has(FieldType $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /**
     * The value of the boxes that were sent. What is not the boxes of this type
     * stays as it was sent, and the form refuses it.
     *
     * @param array<array-key, mixed> $boxes
     */
    public static function read(FieldType $type, array $boxes): mixed
    {
        if ($type === FieldType::Duration) {
            return self::readDuration($boxes);
        }

        $names = $type === FieldType::DateTime ? ['year', 'month', 'day', 'hour', 'minute'] : ['year', 'month', 'day'];
        $parts = [];

        foreach ($names as $name) {
            $part = $boxes[$name] ?? null;

            if (!is_string($part) || preg_match('/^\d{1,4}$/D', $part) !== 1) {
                return $boxes;
            }

            $parts[$name] = (int) $part;
        }

        $day = type_factory::get_calendar_instance()->convert_to_gregorian($parts['year'], $parts['month'], $parts['day'], $parts['hour'] ?? 0, $parts['minute'] ?? 0);
        $date = sprintf('%04d-%02d-%02d', $day['year'], $day['month'], $day['day']);

        if ($type === FieldType::Date) {
            return $date;
        }

        $text = $date . sprintf('T%02d:%02d', $day['hour'], $day['minute']);
        $zone = core_date::get_user_timezone_object();
        $read = IsoDateGrammar::read($text, $zone);

        // An hour that the clock of the person skips, or a day that the month does
        // not have, takes the name of the zone, so the form refuses it.
        return $read === null ? $text . ' ' . $zone->getName() : $read['instant']->format('Y-m-d\TH:iP');
    }

    /**
     * A value of the form as the field of Moodle takes it. A value that is not a
     * date shows as no date.
     *
     * @param DateTimeZone $zone the one of a date with its time that has no offset
     *
     * @return null|array{number: int, timeunit: int, enabled: int}|int|string
     */
    public static function show(FieldType $type, mixed $value, DateTimeZone $zone): array|int|string|null
    {
        if (is_int($value) || (is_string($value) && is_numeric($value))) {
            return match (true) {
                (int) $value !== 0 => $value,
                // For Moodle a zero is no value, with the box that enables the field off.
                $type === FieldType::Duration => ['number' => 0, 'timeunit' => 60, 'enabled' => 1],
                default => 1,
            };
        }

        if ($type === FieldType::Duration) {
            return null;
        }

        $moment = $value instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($value) : null;

        if ($type === FieldType::Date) {
            // A day is the same day for everyone, so it is the start of that day for this person.
            $day = $moment?->format('Y-m-d') ?? (is_string($value) ? substr($value, 0, 10) : null);
            $moment = IsoDateGrammar::read($day, core_date::get_user_timezone_object())['instant'] ?? null;
        } else {
            $moment ??= IsoDateGrammar::read($value, $zone)['instant'] ?? null;
        }

        // The first second of 1970 is a zero too.
        return $moment === null ? null : ($moment->getTimestamp() ?: 1);
    }

    /**
     * @param array<array-key, mixed> $boxes
     */
    private static function readDuration(array $boxes): mixed
    {
        $number = is_string($boxes['number'] ?? null) ? trim($boxes['number']) : null;
        $unit = $boxes['timeunit'] ?? null;

        if ($number === '') {
            return null;
        }

        if ($number === null || !is_numeric($number) || !is_string($unit) || preg_match('/^\d{1,6}$/D', $unit) !== 1) {
            return $boxes;
        }

        $seconds = round((float) $number * (int) $unit);

        return abs($seconds) < PHP_INT_MAX ? (int) $seconds : $boxes;
    }
}
