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

use dml_read_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use moodle_recordset;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * On mssql the adapter finishes what the dialect appends: the ORDER BY that
 * OFFSET needs, the lock hint after the locked table, and the upsert as a
 * MERGE. Other families run the statement as written.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionAdapterMssqlTest extends TestCase
{
    #[Test]
    #[DataProvider('reads')]
    public function fetchAllRunsTheFinishedStatement(string $sql, string $expected): void
    {
        $db = $this->db('mssql');
        $db->expects($this->once())->method('get_recordset_sql')->with($expected, ['x' => 1])->willReturn(new moodle_recordset([]));

        $this->assertSame([], (new MoodleConnectionAdapter($db, 'local_test', null, []))->fetchAll($sql, ['x' => 1]));
    }

    #[Test]
    #[DataProvider('reads')]
    public function fetchAndCursorRunTheFinishedStatementToo(string $sql, string $expected): void
    {
        $db = $this->db('mssql');
        $db->expects($this->once())->method('get_record_sql')->with($expected, null)->willReturn(false);
        $db->expects($this->once())->method('get_recordset_sql')->with($expected, null)->willReturn(new moodle_recordset([]));
        $adapter = new MoodleConnectionAdapter($db, 'local_test', null, []);

        $this->assertNull($adapter->fetch($sql));
        $this->assertSame([], iterator_to_array($adapter->cursor($sql)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function reads(): iterable
    {
        yield 'pagination without ORDER BY' => [
            'SELECT * FROM {t} WHERE a = 1 OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT * FROM {t} WHERE a = 1 ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'offset only without ORDER BY' => [
            'SELECT * FROM {t} OFFSET 5 ROWS',
            'SELECT * FROM {t} ORDER BY (SELECT NULL) OFFSET 5 ROWS',
        ];

        yield 'pagination with ORDER BY' => [
            'SELECT * FROM {t} ORDER BY id OFFSET 2 ROWS FETCH NEXT 2 ROWS ONLY',
            'SELECT * FROM {t} ORDER BY id OFFSET 2 ROWS FETCH NEXT 2 ROWS ONLY',
        ];

        yield 'ORDER BY only in a subquery' => [
            'SELECT * FROM {t} WHERE id IN (SELECT TOP 5 id FROM {u} ORDER BY id) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT * FROM {t} WHERE id IN (SELECT TOP 5 id FROM {u} ORDER BY id) ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'ORDER BY only in a literal' => [
            "SELECT * FROM {t} WHERE a = 'ORDER BY' OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY",
            "SELECT * FROM {t} WHERE a = 'ORDER BY' ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY",
        ];

        yield 'update lock' => [
            'SELECT name FROM {t} WHERE id = 1 WITH (UPDLOCK, ROWLOCK)',
            'SELECT name FROM {t} WITH (UPDLOCK, ROWLOCK) WHERE id = 1',
        ];

        yield 'share lock after an alias' => [
            'SELECT a.name FROM {t} a WHERE a.id = 1 WITH (HOLDLOCK, ROWLOCK)',
            'SELECT a.name FROM {t} a WITH (HOLDLOCK, ROWLOCK) WHERE a.id = 1',
        ];

        yield 'lock after an AS alias, before a join' => [
            'SELECT a.name FROM {t} AS a JOIN {u} b ON b.id = a.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT a.name FROM {t} AS a WITH (UPDLOCK, ROWLOCK) JOIN {u} b WITH (UPDLOCK, ROWLOCK) ON b.id = a.id',
        ];

        yield 'lock on every source: left join and comma' => [
            'SELECT * FROM {t} a LEFT JOIN {u} AS b ON b.id = a.id, {v} WHERE a.id = 1 WITH (HOLDLOCK, ROWLOCK)',
            'SELECT * FROM {t} a WITH (HOLDLOCK, ROWLOCK) LEFT JOIN {u} AS b WITH (HOLDLOCK, ROWLOCK) ON b.id = a.id, {v} WITH (HOLDLOCK, ROWLOCK) WHERE a.id = 1',
        ];

        yield 'comma with no space' => [
            'SELECT * FROM {a} a,{b} b WHERE a.id = b.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK),{b} b WITH (UPDLOCK, ROWLOCK) WHERE a.id = b.id',
        ];

        yield 'space before the comma only' => [
            'SELECT * FROM {a} a ,{b} b WHERE a.id = b.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK) ,{b} b WITH (UPDLOCK, ROWLOCK) WHERE a.id = b.id',
        ];

        yield 'JOIN with no space' => [
            'SELECT * FROM {a} a CROSS JOIN{b} b WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK) CROSS JOIN{b} b WITH (UPDLOCK, ROWLOCK)',
        ];

        yield 'a dotted column named offset in an ON' => [
            'SELECT * FROM {a} a JOIN {b} b ON b.offset = a.id JOIN {c} c ON c.id = a.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK) JOIN {b} b WITH (UPDLOCK, ROWLOCK) ON b.offset = a.id JOIN {c} c WITH (UPDLOCK, ROWLOCK) ON c.id = a.id',
        ];

        yield 'a bracketed column named where in an ON' => [
            'SELECT * FROM {a} a JOIN {b} b ON b.[where] = a.id JOIN {c} c ON c.id = a.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK) JOIN {b} b WITH (UPDLOCK, ROWLOCK) ON b.[where] = a.id JOIN {c} c WITH (UPDLOCK, ROWLOCK) ON c.id = a.id',
        ];

        yield 'a bracketed column named order by, then a comma source' => [
            'SELECT * FROM {a} a JOIN {b} b ON b.[order by] = a.id, {c} c WHERE c.id = a.id WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {a} a WITH (UPDLOCK, ROWLOCK) JOIN {b} b WITH (UPDLOCK, ROWLOCK) ON b.[order by] = a.id, {c} c WITH (UPDLOCK, ROWLOCK) WHERE c.id = a.id',
        ];

        yield 'DISTINCT orders by the first column' => [
            'SELECT DISTINCT name FROM {t} OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT DISTINCT name FROM {t} ORDER BY 1 OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'UNION orders by the first column' => [
            'SELECT id FROM {t} UNION SELECT id FROM {u} OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT id FROM {t} UNION SELECT id FROM {u} ORDER BY 1 OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'EXCEPT orders by the first column' => [
            'SELECT id FROM {t} EXCEPT SELECT id FROM {u} OFFSET 2 ROWS',
            'SELECT id FROM {t} EXCEPT SELECT id FROM {u} ORDER BY 1 OFFSET 2 ROWS',
        ];

        yield 'DISTINCT only in a subquery keeps SELECT NULL' => [
            'SELECT * FROM {t} WHERE id IN (SELECT DISTINCT id FROM {u}) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT * FROM {t} WHERE id IN (SELECT DISTINCT id FROM {u}) ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'an ordered UNION member page runs as written' => [
            'SELECT id FROM {t} UNION SELECT * FROM (SELECT id FROM {u} ORDER BY id OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY) AS union_part_1',
            'SELECT id FROM {t} UNION SELECT * FROM (SELECT id FROM {u} ORDER BY id OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY) AS union_part_1',
        ];

        yield 'lock before the pagination' => [
            'SELECT * FROM {t} ORDER BY id WITH (UPDLOCK, ROWLOCK) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
            'SELECT * FROM {t} WITH (UPDLOCK, ROWLOCK) ORDER BY id OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'a hint written by hand in place runs as written' => [
            'SELECT * FROM {t} WITH (UPDLOCK, ROWLOCK) WHERE id = 1',
            'SELECT * FROM {t} WITH (UPDLOCK, ROWLOCK) WHERE id = 1',
        ];

        yield 'lock and pagination' => [
            'SELECT * FROM {t} WHERE a = 1 OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY WITH (UPDLOCK, ROWLOCK)',
            'SELECT * FROM {t} WITH (UPDLOCK, ROWLOCK) WHERE a = 1 ORDER BY (SELECT NULL) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY',
        ];

        yield 'lock with a FROM in a subquery first' => [
            'SELECT (SELECT COUNT(*) FROM {u}) AS c, name FROM {t} WHERE id = 1 WITH (UPDLOCK, ROWLOCK)',
            'SELECT (SELECT COUNT(*) FROM {u}) AS c, name FROM {t} WITH (UPDLOCK, ROWLOCK) WHERE id = 1',
        ];

        yield 'nothing to finish' => ['SELECT 1', 'SELECT 1'];
    }

    #[Test]
    public function fetchNextZeroRowsReadsNothing(): void
    {
        $sql = 'SELECT * FROM {t} ORDER BY id OFFSET 0 ROWS FETCH NEXT 0 ROWS ONLY';
        $db = $this->db('mssql');
        $db->expects($this->never())->method('get_record_sql');
        $db->expects($this->never())->method('get_recordset_sql');
        $adapter = new MoodleConnectionAdapter($db, 'local_test', null, []);

        $this->assertNull($adapter->fetch($sql));
        $this->assertSame([], $adapter->fetchAll($sql));
        $this->assertSame([], iterator_to_array($adapter->cursor($sql)));
    }

    #[Test]
    #[DataProvider('unlockableReads')]
    public function aLockThatCannotCoverEveryTableIsRefused(string $sql): void
    {
        $db = $this->db('mssql');
        $db->expects($this->never())->method('get_recordset_sql');

        $this->expectException(MiddagPersistenceException::class);
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->fetchAll($sql);
    }

    /** @return iterable<string, array{string}> */
    public static function unlockableReads(): iterable
    {
        yield 'derived table' => ['SELECT * FROM (SELECT id FROM {t}) s WITH (UPDLOCK, ROWLOCK)'];

        yield 'derived table in a join' => ['SELECT * FROM {t} a JOIN (SELECT id FROM {u}) b ON b.id = a.id WITH (UPDLOCK, ROWLOCK)'];

        yield 'CTE name' => ['WITH x AS (SELECT id FROM {t}) SELECT * FROM x WITH (UPDLOCK, ROWLOCK)'];

        yield 'table without braces' => ['SELECT * FROM mdl_t WITH (UPDLOCK, ROWLOCK)'];

        yield 'union' => ['SELECT id FROM {t} UNION SELECT id FROM {u} WITH (UPDLOCK, ROWLOCK)'];

        yield 'apply' => ['SELECT * FROM {t} a CROSS APPLY (SELECT 1 AS x) b WITH (UPDLOCK, ROWLOCK)'];

        yield 'no FROM' => ['SELECT 1 WITH (UPDLOCK, ROWLOCK)'];

        yield 'quoted alias' => ['SELECT * FROM {a} a JOIN {b} "b" ON "b".id = a.id WITH (UPDLOCK, ROWLOCK)'];

        yield 'bracketed alias' => ['SELECT * FROM {a} [a] WITH (UPDLOCK, ROWLOCK)'];

        yield 'AS before a quoted alias' => ['SELECT * FROM {a} AS "a" WITH (UPDLOCK, ROWLOCK)'];

        yield 'an alias named offset ends the list early' => ['SELECT * FROM {a} offset JOIN {b} b ON b.id = offset.id WITH (UPDLOCK, ROWLOCK)'];

        yield 'a hint already written on a source' => ['SELECT * FROM {a} a WITH (NOLOCK) JOIN {b} b ON b.id = a.id WITH (UPDLOCK, ROWLOCK)'];
    }

    #[Test]
    #[DataProvider('unorderedInnerPages')]
    public function anInnerPageWithoutItsOwnOrderIsRefused(string $sql): void
    {
        $db = $this->db('mssql');
        $db->expects($this->never())->method('get_recordset_sql');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('needs its own ORDER BY');
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->fetchAll($sql);
    }

    /** @return iterable<string, array{string}> */
    public static function unorderedInnerPages(): iterable
    {
        yield 'union member' => ['SELECT id FROM {t} UNION SELECT * FROM (SELECT id FROM {u} OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY) AS union_part_1'];

        yield 'subquery' => ['SELECT * FROM {t} WHERE id IN (SELECT id FROM {u} OFFSET 1 ROWS)'];

        yield 'ORDER BY only in a deeper subquery' => ['SELECT * FROM (SELECT id FROM {u} WHERE id IN (SELECT id FROM {v} ORDER BY id OFFSET 0 ROWS) OFFSET 0 ROWS FETCH NEXT 1 ROWS ONLY) s'];
    }

    #[Test]
    public function otherFamiliesRunTheStatementAsWritten(): void
    {
        $sql = 'SELECT * FROM {t} OFFSET 0 ROWS FETCH NEXT 0 ROWS ONLY WITH (UPDLOCK, ROWLOCK)';
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_recordset_sql')->with($sql, null)->willReturn(new moodle_recordset([]));

        (new MoodleConnectionAdapter($db, 'local_test', null, []))->fetchAll($sql);
    }

    #[Test]
    #[DataProvider('upserts')]
    public function anUpsertRunsAsAMergeThatSelectsItsCount(string $sql, string $merge): void
    {
        $batch = 'DECLARE @middag_nocount INT = @@OPTIONS & 512; DECLARE @middag_count INT; SET NOCOUNT ON;'
            . ' BEGIN TRY ' . $merge . ' SET @middag_count = @@ROWCOUNT; END TRY'
            . ' BEGIN CATCH IF @middag_nocount = 0 SET NOCOUNT OFF; THROW; END CATCH;'
            . ' IF @middag_nocount = 0 SET NOCOUNT OFF; SELECT @middag_count AS n';
        $transaction = new moodle_transaction();
        $db = $this->db('mssql', $transaction);
        $db->expects($this->never())->method('execute');
        $db->expects($this->exactly(2))->method('get_field_sql')
            ->willReturnCallback(function (string $query, ?array $params) use ($batch): string {
                if ($query === 'SELECT @@OPTIONS & 512 AS n') {
                    return '0';
                }

                $this->assertSame($batch, $query);
                $this->assertSame([1, 'a'], $params);

                return '1';
            });

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql, [1, 'a']));
        $this->assertTrue($transaction->committed);
    }

    /** @return iterable<string, array{string, string}> */
    public static function upserts(): iterable
    {
        yield 'update' => [
            'INSERT INTO {t} (id, name) VALUES (?, ?) ON CONFLICT (id) DO UPDATE SET name = excluded.name',
            'MERGE INTO {t} WITH (HOLDLOCK) AS middag_target USING (VALUES (?, ?)) AS middag_source (id, name)'
            . ' ON middag_target.id = middag_source.id'
            . ' WHEN MATCHED THEN UPDATE SET name = middag_source.name'
            . ' WHEN NOT MATCHED THEN INSERT (id, name) VALUES (middag_source.id, middag_source.name);',
        ];

        yield 'nothing to update, one row' => [
            'INSERT INTO {t} (id, name) VALUES (?, ?) ON CONFLICT (id) DO NOTHING',
            'MERGE INTO {t} WITH (HOLDLOCK) AS middag_target USING (VALUES (?, ?)) AS middag_source (id, name)'
            . ' ON middag_target.id = middag_source.id'
            . ' WHEN NOT MATCHED THEN INSERT (id, name) VALUES (middag_source.id, middag_source.name);',
        ];

        yield 'nothing to update, two rows, two keys: the first row of a key wins' => [
            "INSERT INTO {t} (a, b, c) VALUES (1, 'x, (y)', 3), (?, COALESCE(?, 'z'), ?) ON CONFLICT (a, b) DO NOTHING",
            'MERGE INTO {t} WITH (HOLDLOCK) AS middag_target USING (SELECT a, b, c FROM (SELECT *, ROW_NUMBER() OVER (PARTITION BY a, b ORDER BY middag_row) AS middag_rank'
            . " FROM (VALUES (1, 'x, (y)', 3, 1), (?, COALESCE(?, 'z'), ?, 2)) AS middag_rows (a, b, c, middag_row)) AS middag_ranked WHERE middag_rank = 1 OR a IS NULL OR b IS NULL) AS middag_source (a, b, c)"
            . ' ON middag_target.a = middag_source.a AND middag_target.b = middag_source.b'
            . ' WHEN NOT MATCHED THEN INSERT (a, b, c) VALUES (middag_source.a, middag_source.b, middag_source.c);',
        ];
    }

    #[Test]
    #[DataProvider('nocountBefore')]
    public function aFailedMergeBatchPutsNocountBackAndRethrowsTheOriginal(string $before, bool $restored): void
    {
        $failure = new dml_read_exception('invalid object name');
        $db = $this->db('mssql');
        $db->method('get_field_sql')->willReturnCallback(static function (string $query) use ($before, $failure): string {
            if ($query === 'SELECT @@OPTIONS & 512 AS n') {
                return $before;
            }

            throw $failure;
        });
        $db->method('rollback_delegated_transaction')->willThrowException($failure);
        $db->expects($restored ? $this->once() : $this->never())->method('execute')->with('SET NOCOUNT OFF', null);

        try {
            (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('INSERT INTO {missing} (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function nocountBefore(): iterable
    {
        yield 'off before: set off again' => ['0', true];

        yield 'on before: left alone' => ['512', false];
    }

    #[Test]
    public function aFailingNocountResetDoesNotHideTheOriginalError(): void
    {
        $failure = new dml_read_exception('invalid object name');
        $db = $this->db('mssql');
        $db->method('get_field_sql')->willReturnCallback(static function (string $query) use ($failure): string {
            if ($query === 'SELECT @@OPTIONS & 512 AS n') {
                return '0';
            }

            throw $failure;
        });
        $db->method('rollback_delegated_transaction')->willThrowException($failure);
        $db->method('execute')->willThrowException(new RuntimeException('connection gone'));

        try {
            (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('INSERT INTO {missing} (id) VALUES (1) ON CONFLICT (id) DO NOTHING');
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }
    }

    #[Test]
    public function anUpsertOnPostgresStaysAnInsert(): void
    {
        $sql = 'INSERT INTO {t} (id, name) VALUES (?, ?) ON CONFLICT (id) DO UPDATE SET name = excluded.name';
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_field_sql')
            ->with("WITH middag_affected AS ({$sql}\n RETURNING 1) SELECT COUNT(*) FROM middag_affected", [1, 'a'])
            ->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql, [1, 'a']));
    }

    #[Test]
    #[DataProvider('escapeStrings')]
    public function postgresSeesARETURNINGAfterAnEscapeString(string $sql): void
    {
        $db = $this->db('postgres');
        $db->expects($this->never())->method('get_field_sql');

        $this->expectException(MiddagPersistenceException::class);
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql);
    }

    /** @return iterable<string, array{string}> */
    public static function escapeStrings(): iterable
    {
        yield 'escaped quote' => ["UPDATE {t} SET a = E'\\'' RETURNING id, b = 'x'"];

        yield 'escaped backslash then quote' => ["UPDATE {t} SET a = e'\\\\' RETURNING id"];
    }

    #[Test]
    public function postgresAllowsRETURNINGInsideAnEscapeString(): void
    {
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute("UPDATE {t} SET a = E'it\\'s RETURNING id'"));
    }

    /**
     * @return MockObject&moodle_database
     */
    private function db(string $family, ?moodle_transaction $transaction = null): MockObject
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_dbfamily')->willReturn($family);
        $db->method('start_delegated_transaction')->willReturn($transaction ?? new moodle_transaction());

        return $db;
    }
}
