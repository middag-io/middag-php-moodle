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

use Iterator;
use stdClass;

/**
 * A recordset over rows held in memory, with Moodle's `close()`.
 *
 * @internal
 *
 * @implements Iterator<int, stdClass>
 */
final class FakeRecordset implements Iterator
{
    private int $position = 0;

    /** @var list<stdClass> */
    private array $rows;

    /**
     * @param list<stdClass> $rows
     */
    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
    }

    public function current(): stdClass
    {
        return $this->rows[$this->position];
    }

    public function key(): int
    {
        return $this->position;
    }

    public function next(): void
    {
        ++$this->position;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function valid(): bool
    {
        return isset($this->rows[$this->position]);
    }

    public function close(): void {}
}
