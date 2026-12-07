<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Persistence\Query;

use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MDL-028 item 38: the framework builder is mutable and `clone()` branches it,
 * also when it runs over the Moodle adapter; the adapter never alters that.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class QueryBuilderMutabilityTest extends TestCase
{
    #[Test]
    public function everyFluentMethodChangesTheReceiver(): void
    {
        $query = $this->builder();
        $returned = $query->where('a', 1);
        $query->where('b', 2);

        $this->assertSame($query, $returned);
        $this->assertSame(2, $query->countWheres());
        $this->assertCount(2, $query->getBindings());
    }

    #[Test]
    public function cloneBranchesASharedBase(): void
    {
        $base = $this->builder()->where('a', 1);
        $branch = $base->clone()->where('b', 2);

        $this->assertNotSame($base, $branch);
        $this->assertSame(1, $base->countWheres());
        $this->assertSame(2, $branch->countWheres());
        $this->assertSame([1], $base->getBindings());
    }

    #[Test]
    public function aTerminalLeavesTheCallersBuilderUnchanged(): void
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_record_sql')->willReturn(false);
        $query = (new QueryBuilder('middag_item', new MoodleConnectionAdapter($db, 'local_test')))->where('a', 1);
        $before = $query->toSql();

        $this->assertNull($query->first());
        $this->assertSame($before, $query->toSql());
    }

    #[Test]
    public function theCompiledTableCarriesTheComponentPrefixInMoodleBraces(): void
    {
        $this->assertStringContainsString('{local_test_middag_item}', $this->builder()->toSql());
    }

    private function builder(): QueryBuilder
    {
        return new QueryBuilder('middag_item', new MoodleConnectionAdapter($this->createStub(moodle_database::class), 'local_test'));
    }
}
