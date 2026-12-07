<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Database;

use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use moodle_recordset;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * MDL-028 item 38: every query the builder runs goes through `$DB` with the
 * Moodle table braces (the prefix is Moodle's), and transactions are Moodle's
 * delegated transactions.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionAdapterDmlTest extends TestCase
{
    private MockObject&moodle_database $db;

    private MoodleConnectionAdapter $adapter;

    protected function setUp(): void
    {
        $this->db = $this->createMock(moodle_database::class);
        $this->adapter = new MoodleConnectionAdapter($this->db, 'local_test');
    }

    #[Test]
    public function aBuilderReadGoesThroughGetRecordSqlWithTheBracedPhysicalTable(): void
    {
        $this->db->expects($this->once())->method('get_record_sql')
            ->with($this->stringContains('{local_test_middag_item}'), [7])
            ->willReturn(false);

        $this->assertNull((new QueryBuilder('middag_item', $this->adapter))->where('id', 7)->first());
    }

    #[Test]
    public function aBuilderListGoesThroughARecordsetAndClosesIt(): void
    {
        $recordset = new moodle_recordset([(object) ['id' => 1]]);
        $this->db->expects($this->once())->method('get_recordset_sql')
            ->with($this->stringContains('{local_test_middag_item}'))
            ->willReturn($recordset);

        $this->assertSame([['id' => 1]], (new QueryBuilder('middag_item', $this->adapter))->get());
        $this->assertTrue($recordset->closed);
    }

    #[Test]
    public function aWriteGoesThroughTheRecordHelpersWithThePhysicalName(): void
    {
        $this->db->expects($this->once())->method('insert_record')
            ->with('local_test_middag_item', $this->anything())
            ->willReturn(5);

        $this->assertSame(5, (new QueryBuilder('middag_item', $this->adapter))->insertGetId(['name' => 'x']));
    }

    #[Test]
    public function transactionsAreMoodleDelegatedTransactions(): void
    {
        $txn = new moodle_transaction();
        $this->db->expects($this->once())->method('start_delegated_transaction')->willReturn($txn);
        $this->db->expects($this->once())->method('rollback_delegated_transaction');

        try {
            $this->adapter->transaction(static function (): never {
                throw new RuntimeException('boom');
            });
            $this->fail('The failure must propagate.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('boom', $runtimeException->getMessage());
            $this->assertFalse($txn->committed);
        }
    }
}
