<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Schedule;

use core\task\manager;
use LogicException;
use Middag\Framework\Bus\Console\RunRecurringCommand;
use Middag\Framework\Tests\Cases\Schedule\Notices;
use Middag\Moodle\Tests\Cases\Host\FileLog;
use Middag\Moodle\Tests\Cases\Host\SiteProcess;
use RuntimeException;

/**
 * Each look of a case is one run of the cron of Moodle, in a process of its own
 * and at the time of the case. A run stays in its process until the case ends
 * it, so two of them are at the same time for real.
 */
final class ScheduleAdapter
{
    private readonly FileLog $log;

    /** @var array<string, array<int, SiteProcess>> the runs that did not end, by schedule and number */
    private array $running = [];

    /** @var array<int, int> when each process began, by the id of its object */
    private array $since = [];

    /** @var array<string, int> */
    private array $count = [];

    private readonly bool $late;

    /**
     * @param array<string, mixed> $suite
     * @param array<string, mixed> $case
     */
    public function __construct(private readonly array $suite, array $case, private readonly string $folder)
    {
        global $DB;

        // A run that the case ends later did not die: it is late.
        $this->late = array_column($case['steps'], 'run') !== [];

        $this->log = new FileLog("{$folder}/log");
        SiteProcess::application($folder, ['environment' => 'test', 'logger' => $this->log]);
        // Only the schedules of the case: the ones of Moodle have nothing to do here.
        $DB->set_field('task_scheduled', 'disabled', 1, []);
        manager::reset_scheduled_tasks_for_component('local_cases');
        // A cron that began before this leaves its work to the next one, and the case is in the past.
        set_config('scheduledtaskreset', 0);
    }

    public function remove(): void
    {
        foreach (array_merge(...array_values($this->running)) as $process) {
            $process->die();
        }
        SiteProcess::settings([]);
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function start(array $step): array
    {
        global $CFG, $DB;

        // The place of the schedules is the one of the server.
        $zone = $this->suite['schedules'][$step['only'][0]]['zone'] ?? 'UTC';
        SiteProcess::settings(['timezone' => $zone]);
        [$before, $CFG->timezone] = [$CFG->timezone, $zone];

        try {
            foreach ($step['only'] as $name) {
                $task = manager::get_scheduled_task("local_cases\\task\\{$name}");
                $next = self::inZone($zone, static fn (): int => $task->get_next_scheduled_time((int) strtotime($step['at'])));
                $DB->update_record('task_scheduled', (object) ['id' => $DB->get_field('task_scheduled', 'id', ['classname' => "\\local_cases\\task\\{$name}"], MUST_EXIST), 'disabled' => 0, 'customised' => 1, 'lastruntime' => 0, 'faildelay' => 0, 'timestarted' => null, 'nextruntime' => $next]);
            }
        } finally {
            $CFG->timezone = $before;
        }

        return [];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function tick(array $step): array
    {
        // Moodle takes what was due before this second, and the cases count minutes.
        $at = (int) strtotime($step['at']) + 1;
        $this->bury($at);
        $process = new SiteProcess($this->folder, $at, ['admin/cli/cron.php', '--keep-alive=0']);
        $skipped = $this->notices()->skipped();

        if ($process->begun === null) {
            if ($process->code() !== 0) {
                throw new RuntimeException($process->output());
            }

            return ['started' => [], 'runs' => [], 'skipped' => $skipped];
        }

        return ['started' => [$process->begun['schedule']], 'runs' => [$this->keep($process, $at)], 'skipped' => $skipped];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function end(array $step): array
    {
        $number = $step['run'] ?? array_key_last($this->running[$step['name']] ?? []) ?? throw new LogicException('Nothing runs.');
        $process = $this->running[$step['name']][$number] ?? throw new LogicException('That run did not begin.');
        unset($this->running[$step['name']][$number]);
        $process->end((int) strtotime($step['at']) + 1);

        if ($process->begun !== null) {
            throw new LogicException('Another run began right after this one.');
        }

        return ['ended' => $process->code() === 0];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function run(array $step): array
    {
        $at = (int) strtotime($step['at']);
        $process = new SiteProcess($this->folder, $at, ['local/cases/cli/recurring.php', str_replace('_', '', ucwords($step['name'], '_')), '--by=' . $step['by']]);
        $by = $this->notices()->askedBy();

        if ($process->begun !== null) {
            $this->keep($process, $at);

            return ['started' => true, 'by' => $by, 'code' => null];
        }

        return ['started' => false, 'by' => $by, 'code' => $process->code() === RunRecurringCommand::ALREADY_RUNNING ? 'already_running' : $process->output()];
    }

    /** The case gives a turn of one hour to a process that died. Here the turn is of the process, and ends with it. */
    private function bury(int $at): void
    {
        foreach ($this->running as $name => $processes) {
            foreach ($processes as $number => $process) {
                if (!$this->late && $at - $this->since[spl_object_id($process)] >= $this->suite['turn_s']) {
                    $process->die();
                    unset($this->running[$name][$number]);
                }
            }
        }
    }

    /** What the processes wrote in the log of the plugin since the last time. */
    private function notices(): Notices
    {
        $notices = new Notices();

        foreach ($this->log->read() as [$level, $message, $context]) {
            $notices->log($level, $message, $context);
        }

        return $notices;
    }

    private function keep(SiteProcess $process, int $at): int
    {
        $name = $process->begun['schedule'];
        $number = $this->count[$name] = ($this->count[$name] ?? 0) + 1;
        $this->running[$name][$number] = $process;
        $this->since[spl_object_id($process)] = $at;

        return $number;
    }

    /** @param callable(): int $work */
    private static function inZone(string $zone, callable $work): int
    {
        $before = date_default_timezone_get();
        date_default_timezone_set($zone);

        try {
            return $work();
        } finally {
            date_default_timezone_set($before);
        }
    }
}
