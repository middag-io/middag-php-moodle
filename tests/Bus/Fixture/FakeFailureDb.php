<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use LogicException;
use RuntimeException;
use stdClass;

/**
 * The part of Moodle's `$DB` the failure transport calls, over rows in memory.
 *
 * @internal
 */
final class FakeFailureDb
{
    /** @var array<int, stdClass> */
    public array $rows = [];

    public bool $failInsert = false;

    /** Makes every select throw, as Moodle does for a column the table lacks. */
    public bool $failSelect = false;

    /** Inserts allowed before the fake throws: a guard that turns an endless resend into a failure. */
    public int $insertLimit = 1000;

    public int $inserts = 0;

    /** @var list<string> */
    public array $tables = [];

    /** @var array<int, stdClass> the rows of `task_adhoc` */
    public array $tasks = [];

    /** How many times the rows that Moodle gave up on were read. */
    public int $givenUpReads = 0;

    private int $sequence = 0;

    public function insert_record(string $table, stdClass $record): false|int
    {
        $this->tables[] = $table;

        if ($this->failInsert) {
            return false;
        }

        if (++$this->inserts > $this->insertLimit) {
            throw new LogicException(sprintf('More than %d inserts: the failed messages are resent without end.', $this->insertLimit));
        }

        $record->id = ++$this->sequence;
        $this->rows[$record->id] = clone $record;

        return $record->id;
    }

    public function get_recordset(string $table, ?array $conditions = null, string $sort = ''): FakeRecordset
    {
        $this->tables[] = $table;
        $rows = $this->rows;
        ksort($rows);

        return new FakeRecordset(array_values($rows));
    }

    /**
     * Understands the one select the transport sends: `availableat <= :now`,
     * sorted by `availableat ASC, id ASC` or by `id ASC`.
     *
     * @param array<string, int> $params
     */
    public function get_recordset_select(string $table, string $select, array $params = [], string $sort = ''): FakeRecordset
    {
        $this->tables[] = $table;

        if ($this->failSelect) {
            throw new RuntimeException('Error reading from database');
        }

        if ($select !== 'availableat <= :now' || !\array_key_exists('now', $params)) {
            throw new LogicException('Unexpected select: ' . $select);
        }

        $rows = array_values(array_filter($this->rows, static fn (stdClass $row): bool => (int) ($row->availableat ?? 0) <= $params['now']));

        usort($rows, match ($sort) {
            'availableat ASC, id ASC' => static fn (stdClass $a, stdClass $b): int => [(int) ($a->availableat ?? 0), $a->id] <=> [(int) ($b->availableat ?? 0), $b->id],
            'id ASC' => static fn (stdClass $a, stdClass $b): int => $a->id <=> $b->id,
            default => throw new LogicException('Unexpected sort: ' . $sort),
        });

        return new FakeRecordset($rows);
    }

    /**
     * @param array{component: string, after: int} $params
     *
     * @return array<int, stdClass>
     */
    public function get_records_select(string $table, string $select, array $params = [], string $sort = '', string $fields = '*', int $from = 0, int $limit = 0): array
    {
        if ($sort === 'id ASC' && in_array($select, ['component = :component AND id > :after', 'id > :after'], true)) {
            $rows = array_filter($table === 'task_adhoc' ? $this->tasks : $this->rows, static fn (stdClass $row): bool => $row->id > $params['after'] && ($row->component ?? null) === ($params['component'] ?? null));
            ksort($rows);

            return array_slice($rows, $from, $limit === 0 ? null : $limit, true);
        }

        if ($table !== 'task_adhoc' || $select !== 'component = :component AND attemptsavailable = 0 AND id > :after' || $sort !== 'id ASC') {
            throw new LogicException('Unexpected select: ' . $table . ' ' . $select);
        }

        ++$this->givenUpReads;
        $tasks = array_filter($this->tasks, static fn (stdClass $task): bool => ($task->component ?? null) === $params['component'] && (int) $task->attemptsavailable === 0 && $task->id > $params['after']);
        ksort($tasks);

        return array_slice($tasks, $from, $limit === 0 ? null : $limit, true);
    }

    /**
     * Understands the one count the transport sends: `availableat <= :now`.
     *
     * @param array<string, int> $params
     */
    public function count_records_select(string $table, string $select, array $params = []): int
    {
        $this->tables[] = $table;

        if ($this->failSelect) {
            throw new RuntimeException('Error reading from database');
        }

        if ($select !== 'availableat <= :now' || !\array_key_exists('now', $params)) {
            throw new LogicException('Unexpected select: ' . $select);
        }

        return \count(array_filter($this->rows, static fn (stdClass $row): bool => (int) ($row->availableat ?? 0) <= $params['now']));
    }

    public function get_record(string $table, array $conditions): false|stdClass
    {
        if ($table === 'task_adhoc') {
            return $this->tasks[$conditions['id']] ?? false;
        }

        $this->tables[] = $table;

        return $this->rows[$conditions['id']] ?? false;
    }

    public function delete_records(string $table, array $conditions): bool
    {
        if ($table === 'task_adhoc') {
            unset($this->tasks[$conditions['id']]);

            return true;
        }

        $this->tables[] = $table;
        unset($this->rows[$conditions['id']]);

        return true;
    }

    /**
     * @param array<string, int> $params
     */
    public function delete_records_select(string $table, string $select, ?array $params = null): bool
    {
        $id = $params['id'] ?? 0;

        if ($table === 'task_adhoc' && str_contains($select, 'attemptsavailable = 0') && (int) ($this->tasks[$id]->attemptsavailable ?? 0) !== 0) {
            return true;
        }

        return $this->delete_records($table, ['id' => $id]);
    }

    /**
     * @param array<string, int> $conditions
     */
    public function record_exists(string $table, array $conditions): bool
    {
        return isset(($table === 'task_adhoc' ? $this->tasks : $this->rows)[$conditions['id']]);
    }

    /** A row the serializer cannot decode. */
    public function addPoison(): int
    {
        $row = new stdClass();
        $row->body = '{not json';
        $row->headers = '{"type":"Not\\\A\\\Command"}';
        $row->transport = 'async';
        $row->timecreated = 1;
        $row->availableat = 1;

        return (int) $this->insert_record('x_failed', $row);
    }
}
