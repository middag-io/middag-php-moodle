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

    /** @var list<string> */
    public array $tables = [];

    private int $sequence = 0;

    public function insert_record(string $table, stdClass $record): false|int
    {
        $this->tables[] = $table;

        if ($this->failInsert) {
            return false;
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

    public function get_record(string $table, array $conditions): false|stdClass
    {
        $this->tables[] = $table;

        return $this->rows[$conditions['id']] ?? false;
    }

    public function delete_records(string $table, array $conditions): bool
    {
        $this->tables[] = $table;
        unset($this->rows[$conditions['id']]);

        return true;
    }

    /** A row the serializer cannot decode. */
    public function addPoison(): int
    {
        $row = new stdClass();
        $row->body = '{not json';
        $row->headers = '{"type":"Not\\\A\\\Command"}';
        $row->transport = 'async';
        $row->timecreated = 1;

        return (int) $this->insert_record('x_failed', $row);
    }
}
