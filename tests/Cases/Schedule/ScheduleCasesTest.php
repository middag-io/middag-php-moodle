<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Schedule;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class ScheduleCasesTest extends MoodleTestCase
{
    private ?ScheduleAdapter $schedule = null;

    protected function tearDown(): void
    {
        $this->schedule?->remove();
        parent::tearDown();
    }

    protected static function set(): string
    {
        return 'schedule';
    }

    protected static function elsewhere(): array
    {
        // Every schedule of Moodle is in the zone of the server, and the library refuses a command that declares another one.
        return ['t12' => []];
    }

    protected static function known(): array
    {
        $late = 'One run starts, late, as the case says. Moodle does not say which time it is of: it gives the task no other time than the present.';
        $silent = 'Two runs are never together. Moodle leaves the second one out, and says it to nobody.';

        return [
            't02' => new Known(Outcome::Missing, $late, [2 => ['due']]),
            't03' => new Known(Outcome::Missing, $late, [2 => ['due']]),
            't06' => new Known(Outcome::Missing, $silent, [3 => ['skipped']]),
            't07' => new Known(Outcome::Missing, $silent, [3 => ['skipped'], 4 => ['skipped']]),
            't08' => new Known(Outcome::Missing, $silent, [3 => ['skipped']]),
            't09' => new Known(Outcome::NotHere, 'The turn lasts as long as the process, so who is late never lost it, and no second run begins before it ends.', [3 => ['runs'], 4 => ['ended'], 5 => ['skipped']]),
            't10' => new Known(Outcome::NotHere, 'Moodle calculates the times. On the day that has no 02:30 it runs once, at 03:30, and not at 03:00. Nobody runs step 4, which ends the run of step 3.', [3 => ['started'], 5 => ['started']], [4]),
            't11' => new Known(Outcome::NotHere, 'Moodle calculates the times. On the day that has 01:30 twice, it runs at both.', [4 => ['started']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): ScheduleAdapter
    {
        return $this->schedule = new ScheduleAdapter($suite, $case, $this->project->directory);
    }
}
