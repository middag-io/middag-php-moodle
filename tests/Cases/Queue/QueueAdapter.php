<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Queue;

use LogicException;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Bus\Worker\DeliveryDeadlineException;
use Middag\Framework\Tests\Cases\Queue\Warnings;
use Middag\Moodle\Tests\Cases\Host\FileLog;
use Middag\Moodle\Tests\Cases\Host\SiteProcess;
use Middag\Moodle\Tests\Cases\Queue\App\src\NotACommand;

/**
 * The queue is the table of Moodle, and each worker is a process of
 * `admin/cli/adhoc_task.php` at the time of the case. A worker holds its work
 * until the case ends it, or dies for real.
 *
 * Who finds out that a worker died is a task of Moodle, and only for what began
 * more than one hour before. The cases count 90 seconds. So from a lost worker
 * on, the clock of the site is ahead of the one of the case: see `$ahead`.
 */
final class QueueAdapter
{
    /** The second 0 of a case: 2026-01-01. */
    private const int START = 1767225600;

    /** After how long Moodle asks if a worker died, and how long that work waits. */
    private const int LOST_AFTER = 3601;

    private const int FIRST_WAIT = 60;

    private const array TYPES = ['plain', 'receipt'];

    private readonly FileLog $log;

    private readonly Warnings $warnings;

    private int $ahead = 0;

    /** @var array<string, list<SiteProcess>> the workers of each job, in order */
    private array $workers = [];

    /** @var array<string, array{type: string, at: int}> */
    private array $sent = [];

    /** @var array<int, int> the second in which each worker took its job */
    private array $since = [];

    /** @var list<array{0: null|string, 1: int}> the attempts that end later in the case, so they did not die */
    private readonly array $late;

    /**
     * @param array<string, mixed> $suite
     * @param array<string, mixed> $case
     */
    public function __construct(private readonly array $suite, array $case, private readonly string $folder)
    {
        global $DB;

        $this->late = array_values(array_map(static fn (array $step): array => [$step['id'] ?? null, $step['attempt']], array_filter($case['steps'], static fn (array $step): bool => $step['op'] === 'finish')));
        $this->log = new FileLog("{$folder}/log");
        $this->warnings = new Warnings();
        $transports = ['failed' => new TransportOptions('failed://')];

        foreach (self::TYPES as $name) {
            $type = $this->type($name);
            $waits = $type['retry'];
            $transports[$name] = new TransportOptions("queue://{$name}", retryStrategy: $name === 'plain'
                ? ['jitter' => 0.0]
                : ['max_retries' => $type['max_failures'] - 1, 'delay' => $waits[0] * 1000, 'multiplier' => ($waits[1] ?? $waits[0]) / $waits[0], 'jitter' => 0.0]);
        }
        SiteProcess::application($folder, ['environment' => 'test', 'logger' => $this->log, 'transports' => $transports, 'failureTransport' => 'failed']);
        $DB->delete_records('local_cases_failed');
    }

    public function remove(): void
    {
        array_map(static fn (SiteProcess $worker) => $worker->die(), array_merge(...array_values($this->workers)));
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function enqueue(array $step): array
    {
        $this->sent[$step['id']] = ['type' => $step['type'], 'at' => $step['at']];
        $this->command($step['at'], 'enqueue', ['Middag\Framework\Tests\Cases\Queue\App\src\\' . ucfirst($step['type']), $step['id'], ...($step['undo'] ?? false) ? ['undo'] : []]);

        return ['job' => $step['id'], 'created' => $this->row($step['id'], $step['at']) !== null];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function claim(array $step): array
    {
        $id = $step['id'];
        $before = $this->row($id, $step['at']);

        if ($this->worker($step['at'])) {
            return ['attempt' => count($this->workers[$id] ?? [])] + $this->warned();
        }

        return ['skip' => match (true) {
            $before === null, $before['failed'], $before['running'] => 'not_pending',
            $before['available_at'] > $step['at'] => 'not_due',
            ($this->row($id, $step['at'])['error'] ?? null) === DeliveryDeadlineException::class => 'deadline',
            default => null,
        }];
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function finish(array $step): array
    {
        $worker = $this->workers[$step['id']][$step['attempt'] - 1] ?? null;

        if ($worker === null) {
            return ['error' => 'nobody_took_it'];
        }
        $before = $this->row($step['id'], $step['at']);
        $worker->end(self::START + $this->ahead + $step['at'], array_intersect_key($step, ['result' => 1, 'code' => 1, 'seconds' => 1]));

        if ($worker->begun !== null) {
            throw new LogicException('The work began again with no wait.');
        }
        $after = $this->row($step['id'], $step['at'], $step['code'] ?? null);

        if ($before === $after && $before !== null) {
            return ['error' => 'job_claim_lost'];
        }

        if ($after === null || $after['failed']) {
            return ['status' => $step['result'] === 'hold' && $after !== null ? 'held' : 'ended'] + $this->warned();
        }

        return ['status' => 'pending', 'available_at' => $after['available_at']] + $this->warned();
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function recover(array $step): array
    {
        $lost = [];

        foreach ($this->sent as $id => $sent) {
            $row = $this->row($id, $step['at']);

            if ($row === null || $row['failed'] || $this->bury($id, $step['at'])) {
                continue;
            }

            if ($row['taken']) {
                $this->ahead += self::LOST_AFTER;
                $this->process($step['at'], ['admin/cli/scheduled_task.php', '--execute=\core\task\task_lock_cleanup_task']);
                $this->ahead += self::FIRST_WAIT;

                // Moodle put it back in the line.
                if (!$this->row($id, $step['at'])['taken']) {
                    $lost[] = $id;
                }

                continue;
            }

            if ($step['at'] < $sent['at'] + $this->type($sent['type'])['deadline']) {
                continue;
            }

            if ($this->worker($step['at'])) {
                throw new LogicException("The work of {$id} began again, with no notice that it was lost or late.");
            }
        }

        return ['lost' => $lost] + $this->warned();
    }

    /**
     * @param array<string, mixed> $step
     *
     * @return array<string, mixed>
     */
    public function arrive(array $step): array
    {
        global $DB;

        $type = match ($step['type']) {
            'constructor' => NotACommand::class,
            'shell' => 'shell',
            default => 'Middag\Framework\Tests\Cases\Queue\App\src\\' . ucfirst($step['type']),
        };
        $data = ['body' => json_encode(['id' => $step['type']], JSON_THROW_ON_ERROR), 'headers' => ['type' => $type], 'transport' => 'receipt'];
        $DB->insert_record('task_adhoc', (object) ['component' => 'local_cases', 'classname' => '\local_cases\task\queue_task', 'nextruntime' => self::START - 1, 'timecreated' => self::START, 'customdata' => json_encode($data, JSON_THROW_ON_ERROR)]);
        $built = $this->worker(0) || is_file("{$this->folder}/built");

        if (isset($this->workers[$step['type']])) {
            $this->workers[$step['type']][0]->end(self::START + 1, ['result' => 'done']);
        }

        return ['built' => $built, 'failed' => $this->row($step['type'], 0)['failed'] ?? false];
    }

    /** @return array<string, mixed> */
    private function type(string $name): array
    {
        return ($this->suite['types'][$name] ?? []) + $this->suite['type_defaults'];
    }

    /** One turn of the worker of Moodle. True when a work began. */
    private function worker(int $at): bool
    {
        global $DB;

        // Moodle takes what was due before this second, and not in it.
        $due = $DB->record_exists('task_adhoc', ['component' => 'local_cases', 'nextruntime' => self::START + $this->ahead + $at]);
        $worker = $this->process($at + (int) $due, ['admin/cli/adhoc_task.php', '--execute', '--keep-alive=0']);

        if ($worker->begun === null) {
            return false;
        }
        $this->keep($worker, $at);

        return true;
    }

    private function keep(SiteProcess $worker, int $at): void
    {
        $this->workers[$worker->begun['id']][] = $worker;
        $this->since[spl_object_id($worker)] = $at;
    }

    /** @param list<string> $arguments */
    private function command(int $at, string $name, array $arguments): void
    {
        $process = $this->process($at, ["local/cases/cli/{$name}.php", ...$arguments]);

        if ($process->code() !== 0) {
            throw new LogicException($process->output());
        }
    }

    /** @param list<string> $arguments */
    private function process(int $at, array $arguments): SiteProcess
    {
        return new SiteProcess($this->folder, self::START + $this->ahead + $at, $arguments);
    }

    /** Ends for real the worker that the case lost, when its time is over. True while one still works. */
    private function bury(string $id, int $at): bool
    {
        $works = false;

        foreach ($this->workers[$id] ?? [] as $index => $worker) {
            if (!$worker->runs()) {
                continue;
            }

            if ($at - $this->since[spl_object_id($worker)] < $this->lease($id) || in_array([$id, $index + 1], $this->late, true)) {
                $works = true;
            } else {
                $worker->die();
            }
        }

        return $works;
    }

    private function lease(string $id): int
    {
        return $this->type($this->sent[$id]['type'])['timeout'] + $this->suite['lease_margin'];
    }

    /** @return array{warned: list<string>, may_have_happened: list<string>} since the last time */
    private function warned(): array
    {
        foreach ($this->log->read() as [$level, $message, $context]) {
            // The library of Moodle says the class in the sentence, and the framework beside it.
            if (preg_match('/^A delivery of (\S+) on the transport/', $message, $match) === 1) {
                $context['class'] = $match[1];
            }

            $this->warnings->log($level, $message, $context);
        }

        return $this->warnings->read();
    }

    /**
     * The row of a job, in the queue of Moodle or in the table of what failed. The text of an error is never in it.
     *
     * @return null|array{failed: bool, taken: bool, running: bool, available_at: int, error: null|string}
     */
    private function row(string $id, int $at, ?string $textOfTheError = null): ?array
    {
        global $DB;

        $rows = array_map(fn (object $row): array => json_decode((string) $row->customdata, true) + ['failed' => false, 'taken' => $row->timestarted !== null, 'at' => (int) $row->nextruntime - $this->ahead], array_values($DB->get_records('task_adhoc', ['component' => 'local_cases'], 'id DESC')));
        $rows = [...$rows, ...array_map(static fn (object $row): array => ['body' => $row->body, 'headers' => json_decode((string) $row->headers, true), 'failed' => true, 'taken' => false, 'at' => (int) $row->availableat], array_values($DB->get_records('local_cases_failed', null, 'id DESC')))];

        foreach ($rows as $row) {
            if ((json_decode((string) $row['body'], true)['id'] ?? null) !== $id) {
                continue;
            }

            if ($textOfTheError !== null && str_contains(json_encode($row['headers'], JSON_THROW_ON_ERROR) . $row['body'], $textOfTheError)) {
                throw new LogicException('The text of the error is kept in the row.');
            }

            $errors = json_decode($row['headers']['X-Message-Stamp-error-details'] ?? '[]', true);
            $running = array_filter($this->workers[$id] ?? [], static fn (SiteProcess $worker): bool => $worker->begun !== null && $worker->runs()) !== [];

            return [
                'failed' => $row['failed'],
                'taken' => $row['taken'],
                'running' => !$row['failed'] && $running,
                'available_at' => max($row['at'] - self::START, $this->sent[$id]['at'] ?? 0),
                'error' => end($errors)['exceptionClass'] ?? null,
            ];
        }

        return null;
    }
}
