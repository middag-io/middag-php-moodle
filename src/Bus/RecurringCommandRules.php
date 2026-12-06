<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Moodle\Exception\MoodleConfigurationException;
use ReflectionClass;

/**
 * What Moodle's cron can express of a `#[RecurringCommand]`, in one place.
 *
 * The compile check and {@see ScheduledTaskProjection::row()} both call it, so
 * an expression that Moodle would silently never run is refused at build time
 * and again when the row is built. Moodle evaluates five clock fields in the
 * server time zone, keys a task by its class name and has one scheduler.
 *
 * @internal
 */
final class RecurringCommandRules
{
    /** Field name, lower and upper bound of an integer token. */
    private const array FIELDS = [
        'minute' => [0, 59],
        'hour' => [0, 23],
        'day' => [1, 31],
        'month' => [1, 12],
        'dayofweek' => [0, 7],
    ];

    private const string SUPPORTED = 'Supported tokens per field: "*", "*/n" with n greater than zero, an integer in the field range, a range "a-b", and a comma-separated list of integers and ranges. Ranges: minute 0-59, hour 0-23, day of month 1-31, month 1-12, day of week 0-7 (0 and 7 are Sunday).';

    /**
     * The single `#[RecurringCommand]` of a command class.
     *
     * @param class-string $commandClass
     *
     * @throws MoodleConfigurationException when the class has none or more than one
     */
    public static function attributeOf(string $commandClass): RecurringCommand
    {
        $attributes = (new ReflectionClass($commandClass))->getAttributes(RecurringCommand::class);

        if (count($attributes) !== 1) {
            throw new MoodleConfigurationException(sprintf(
                'The command %s carries %d #[RecurringCommand] attributes; Moodle keys a scheduled task by its class name, so one task class carries exactly one schedule.',
                $commandClass,
                count($attributes),
            ));
        }

        return $attributes[0]->newInstance();
    }

    /**
     * The five Moodle cron fields of a declaration.
     *
     * @return array{minute: string, hour: string, day: string, month: string, dayofweek: string}
     *
     * @throws MoodleConfigurationException for anything Moodle's cron cannot express
     */
    public static function fields(string $commandClass, RecurringCommand $declaration): array
    {
        if ($declaration->every !== null && $declaration->every !== '') {
            throw self::refusal($commandClass, 'every', (string) $declaration->every, 'Moodle fires on clock fields, not on an interval from the last run, so no row can say "every N".');
        }

        foreach (['timezone' => 'Moodle evaluates the fields in the server time zone.', 'jitter' => 'a row of fixed fields cannot randomise a firing.'] as $property => $reason) {
            if ($declaration->{$property} !== null) {
                throw self::refusal($commandClass, $property, (string) $declaration->{$property}, $reason);
            }
        }

        if ($declaration->transports !== null) {
            throw self::refusal($commandClass, 'transports', 'set', 'on Moodle routing decides (#[AsMessage]), and a redispatch list has no place in a task row.');
        }

        $expression = trim((string) $declaration->cron);
        $parts = preg_split('/\s+/', $expression) ?: [];

        if (count($parts) === 1 && preg_match('/^[@#]/', $parts[0]) === 1) {
            throw self::refusal($commandClass, 'cron', $parts[0], 'macro and hash forms are not cron fields.');
        }

        if (count($parts) === 6) {
            throw self::refusal($commandClass, 'second', $parts[0], 'Moodle cron has no seconds field; write five fields.');
        }

        if (count($parts) !== 5) {
            throw self::refusal($commandClass, 'cron', $expression, sprintf('expected five fields, found %d.', count($parts)));
        }

        $fields = [];

        foreach (array_keys(self::FIELDS) as $index => $name) {
            self::checkField($commandClass, $name, $parts[$index]);
            $fields[$name] = $parts[$index];
        }

        return $fields;
    }

    private static function checkField(string $commandClass, string $field, string $token): void
    {
        [$min, $max] = self::FIELDS[$field];

        foreach (explode(',', $token) as $part) {
            if ($part === '*') {
                continue;
            }

            if (preg_match('/^\*\/(\d+)$/', $part, $step) === 1) {
                if ((int) $step[1] < 1) {
                    throw self::refusal($commandClass, $field, $token, 'the step must be greater than zero.');
                }

                continue;
            }

            if (preg_match('/^(\d+)$/', $part, $single) === 1) {
                if ((int) $single[1] < $min || (int) $single[1] > $max) {
                    throw self::refusal($commandClass, $field, $token, sprintf('the value is outside %d-%d.', $min, $max));
                }

                continue;
            }

            if (preg_match('/^(\d+)-(\d+)$/', $part, $range) === 1) {
                if ((int) $range[1] < $min || (int) $range[2] > $max || (int) $range[1] > (int) $range[2]) {
                    throw self::refusal($commandClass, $field, $token, sprintf('the range must be ascending inside %d-%d.', $min, $max));
                }

                continue;
            }

            throw self::refusal($commandClass, $field, $token, 'Moodle cron cannot evaluate this token.');
        }
    }

    private static function refusal(string $commandClass, string $field, string $token, string $reason): MoodleConfigurationException
    {
        return new MoodleConfigurationException(sprintf(
            'The #[RecurringCommand] of %s cannot run on Moodle cron: the %s "%s" is refused, %s %s',
            $commandClass,
            $field,
            $token,
            $reason,
            self::SUPPORTED,
        ));
    }
}
