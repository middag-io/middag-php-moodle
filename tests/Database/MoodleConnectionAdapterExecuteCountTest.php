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

use core\exception\coding_exception;
use ddl_change_structure_exception;
use dml_read_exception;
use dml_write_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * execute() returns the affected-row count: which statements are counted, how
 * each database family counts, the log guard, and the delegated transaction.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionAdapterExecuteCountTest extends TestCase
{
    #[Test]
    #[DataProvider('uncountedStatements')]
    public function aStatementThatIsNotCountedRunsThroughExecuteAndReturnsZero(string $sql): void
    {
        $db = $this->db('postgres');
        $db->expects($this->once())->method('execute')->with($sql, null);
        $db->expects($this->never())->method('get_field_sql');
        $db->expects($this->never())->method('start_delegated_transaction');

        $this->assertSame(0, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql));
    }

    /** @return iterable<string, array{string}> */
    public static function uncountedStatements(): iterable
    {
        yield 'create' => ['CREATE TABLE {t} (id INTEGER)'];

        yield 'drop' => ['DROP TABLE IF EXISTS {t}'];

        yield 'alter after a comment' => ["-- INSERT\nALTER TABLE {t} ADD c INTEGER"];

        yield 'truncate after a block comment' => ['/* DELETE */ TRUNCATE TABLE {t}'];

        yield 'select' => ['SELECT 1'];

        yield 'empty' => ['   '];
    }

    #[Test]
    #[DataProvider('countedStatements')]
    public function postgresCountsThroughADataModifyingCte(string $sql): void
    {
        $db = $this->db('postgres');
        $db->expects($this->never())->method('execute');
        $db->expects($this->once())->method('get_field_sql')
            ->with("WITH middag_affected AS ({$sql}\n RETURNING 1) SELECT COUNT(*) FROM middag_affected", ['a' => 1])
            ->willReturn('3');

        $this->assertSame(3, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql, ['a' => 1]));
    }

    /** @return iterable<string, array{string}> */
    public static function countedStatements(): iterable
    {
        yield 'insert' => ['INSERT INTO {t} (id) VALUES (1)'];

        yield 'lower-case update' => ['update {t} set a = 1'];

        yield 'delete after comments' => ["  -- note\n /* x */\tDELETE FROM {t}"];
    }

    #[Test]
    public function postgresRefusesAStatementThatStartsWithWith(): void
    {
        $db = $this->db('postgres');
        $db->expects($this->never())->method('get_field_sql');
        $db->expects($this->never())->method('start_delegated_transaction');

        $this->expectException(MiddagPersistenceException::class);
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('WITH x AS (SELECT 1) DELETE FROM {t}');
    }

    #[Test]
    public function postgresRefusesATopLevelReturning(): void
    {
        $db = $this->db('postgres');
        $db->expects($this->never())->method('get_field_sql');

        $this->expectException(MiddagPersistenceException::class);
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('UPDATE {t} SET a = 1 RETURNING id');
    }

    #[Test]
    public function postgresAllowsReturningInsideParenthesesLiteralsAndComments(): void
    {
        $sql = "UPDATE {t} SET a = 'returning' /* RETURNING */ WHERE id IN (SELECT id FROM (SELECT 1 AS returning) s) -- RETURNING\n";
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql));
    }

    #[Test]
    #[DataProvider('hiddenReturning')]
    public function postgresRefusesARETURNINGThatALiteralTriesToHide(string $sql): void
    {
        $db = $this->db('postgres');
        $db->expects($this->never())->method('get_field_sql');

        $this->expectException(MiddagPersistenceException::class);
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql);
    }

    /** @return iterable<string, array{string}> */
    public static function hiddenReturning(): iterable
    {
        yield 'quote inside a dollar quote' => ['UPDATE {t} SET a = $q$\'$q$ RETURNING id, b = \'x\''];

        yield 'quote inside an anonymous dollar quote' => ['UPDATE {t} SET a = $$\'$$ RETURNING id, b = \'x\''];

        yield 'comment opener inside a string' => ["UPDATE {t} SET a = '--' RETURNING id"];

        yield 'block comment opener inside a string' => ["UPDATE {t} SET a = '/*' RETURNING id, b = '*/'"];
    }

    #[Test]
    public function postgresAllowsReturningInsideADollarQuote(): void
    {
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('UPDATE {t} SET a = $tag$ RETURNING id $tag$'));
    }

    #[Test]
    #[DataProvider('slowLogBoundary')]
    public function theSlowLogBoundaryFollowsMoodlesMargin(float $logslow, float $elapsed, bool $logged): void
    {
        $this->assertSame($logged, MoodleConnectionAdapter::slowLogged($logslow, $elapsed));
    }

    /** @return iterable<string, array{float, float, bool}> */
    public static function slowLogBoundary(): iterable
    {
        // Moodle logs when logslow < elapsed + 0.00001.
        yield 'well under' => [0.5, 0.0, false];

        yield 'just outside the margin' => [0.5, 0.49998, false];

        yield 'inside the margin' => [0.5, 0.499995, true];

        yield 'at the limit' => [0.5, 0.5, true];

        yield 'over' => [0.5, 0.6, true];
    }

    #[Test]
    public function postgresWrapsAReadFailure(): void
    {
        $failure = new dml_read_exception('dmlreadexception');
        $db = $this->db('postgres');
        $db->method('get_field_sql')->willThrowException($failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DELETE FROM {t}');
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }
    }

    #[Test]
    #[DataProvider('secondQueryFamilies')]
    public function aSecondQueryReadsTheCountRightAfterTheStatement(string $family, string $countSql): void
    {
        $calls = [];
        $db = $this->db($family);
        $db->expects($this->once())->method('execute')->with('UPDATE {t} SET a = :a', ['a' => 1])
            ->willReturnCallback(static function () use (&$calls): bool {
                $calls[] = 'execute';

                return true;
            });
        $db->expects($this->once())->method('get_field_sql')->with($countSql)
            ->willReturnCallback(static function () use (&$calls): string {
                $calls[] = 'count';

                return '2';
            });

        $this->assertSame(2, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('UPDATE {t} SET a = :a', ['a' => 1]));
        $this->assertSame(['execute', 'count'], $calls);
    }

    #[Test]
    public function aNegativeCountOfAStatementThatReturnedRowsReadsAsZero(): void
    {
        $db = $this->db('mysql');
        $db->method('get_field_sql')->willReturn('-1');

        $this->assertSame(0, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('WITH x AS (SELECT 1) SELECT * FROM x'));
    }

    #[Test]
    public function anUnsupportedFamilyThrowsForACountedStatement(): void
    {
        $db = $this->db('oracle');
        $db->expects($this->never())->method('execute');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('unsupported database family "oracle"');
        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DELETE FROM {t}');
    }

    #[Test]
    public function anUnsupportedFamilyStillRunsAStatementThatIsNotCounted(): void
    {
        $db = $this->db('oracle');
        $db->expects($this->once())->method('execute');

        $this->assertSame(0, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DROP TABLE {t}'));
    }

    #[Test]
    #[DataProvider('secondQueryFamilies')]
    public function logallRefusesACountedStatementBeforeItRuns(string $family): void
    {
        $db = $this->db($family);
        $db->expects($this->never())->method('execute');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('logall');
        (new MoodleConnectionAdapter($db, 'local_test', null, ['logall' => 1]))->execute('DELETE FROM {t}');
    }

    #[Test]
    public function logallDoesNotTouchPostgres(): void
    {
        $db = $this->db('postgres');
        $db->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, ['logall' => 1, 'logslow' => 0.000001]))->execute('DELETE FROM {t}'));
    }

    #[Test]
    #[DataProvider('secondQueryFamilies')]
    public function logslowRefusesAStatementSlowEnoughToBeLoggedAndRollsItBack(string $family): void
    {
        $transaction = new moodle_transaction();
        $db = $this->db($family, $transaction);
        $db->expects($this->once())->method('execute')->willReturnCallback(static function (): bool {
            usleep(20000);

            return true;
        });
        $db->expects($this->never())->method('get_field_sql');
        $db->expects($this->once())->method('rollback_delegated_transaction')->with($transaction, $this->isInstanceOf(MiddagPersistenceException::class));

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('logslow');
        (new MoodleConnectionAdapter($db, 'local_test', null, ['logslow' => 0.01]))->execute('DELETE FROM {t}');
    }

    /** @return iterable<string, array{string, string}> */
    public static function secondQueryFamilies(): iterable
    {
        yield 'mysql' => ['mysql', 'SELECT ROW_COUNT()'];

        yield 'mssql' => ['mssql', 'SELECT @@ROWCOUNT AS n'];
    }

    #[Test]
    public function logslowLetsAFastStatementCount(): void
    {
        $db = $this->db('mysql');
        $db->method('get_field_sql')->willReturn('4');

        $this->assertSame(4, (new MoodleConnectionAdapter($db, 'local_test', null, ['logslow' => 30]))->execute('DELETE FROM {t}'));
    }

    #[Test]
    public function theDboptionsDefaultToTheConnectionsOwnOptions(): void
    {
        $db = $this->db('mysql');
        $db->method('export_dbconfig')->willReturn((object) ['dboptions' => ['logall' => true]]);
        $db->expects($this->never())->method('execute');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('logall');
        (new MoodleConnectionAdapter($db, 'local_test'))->execute('DELETE FROM {t}');
    }

    #[Test]
    public function aConnectionWithoutOptionsHasNoGuard(): void
    {
        $db = $this->db('mysql');
        $db->method('export_dbconfig')->willReturn((object) []);
        $db->method('get_field_sql')->willReturn('1');

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test'))->execute('DELETE FROM {t}'));
    }

    #[Test]
    #[DataProvider('trailingText')]
    public function postgresKeepsTheWrapperOutOfATrailingSemicolonOrComment(string $sql, string $wrapped): void
    {
        $db = $this->db('postgres');
        $db->expects($this->once())->method('get_field_sql')
            ->with("WITH middag_affected AS ({$wrapped}\n RETURNING 1) SELECT COUNT(*) FROM middag_affected", null)
            ->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql));
    }

    /** @return iterable<string, array{string, string}> */
    public static function trailingText(): iterable
    {
        yield 'semicolon and whitespace' => ["DELETE FROM {t} WHERE id = 1 ;\n\t ", 'DELETE FROM {t} WHERE id = 1'];

        yield 'line comment' => ['DELETE FROM {t} WHERE id = 1 -- the claim', 'DELETE FROM {t} WHERE id = 1 -- the claim'];
    }

    #[Test]
    #[DataProvider('hostFailures')]
    public function aHostFailureIsAPersistenceExceptionWithTheHostExceptionAsPrevious(string $family, string $sql, Throwable $failure): void
    {
        $db = $this->db($family);
        $db->method('execute')->willThrowException($failure);
        $db->method('get_field_sql')->willThrowException($failure);
        // Moodle rethrows the original from rollback_delegated_transaction().
        $db->method('rollback_delegated_transaction')->willThrowException($failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql);
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }
    }

    /** @return iterable<string, array{string, string, Throwable}> */
    public static function hostFailures(): iterable
    {
        yield 'postgres duplicate key' => ['postgres', 'INSERT INTO {t} (id) VALUES (1)', new dml_write_exception('duplicate')];

        yield 'mysql duplicate key' => ['mysql', 'INSERT INTO {t} (id) VALUES (1)', new dml_write_exception('duplicate')];

        yield 'mssql duplicate key' => ['mssql', 'INSERT INTO {t} (id) VALUES (1)', new dml_write_exception('duplicate')];

        yield 'mysql semicolon' => ['mysql', 'DELETE FROM {t}; DELETE FROM {u}', new coding_exception('multiple statements')];

        yield 'ddl change' => ['postgres', 'ALTER TABLE {t} ADD c INTEGER', new ddl_change_structure_exception('ddl')];

        yield 'uncounted write' => ['mysql', 'TRUNCATE TABLE {t}', new dml_write_exception('locked')];
    }

    #[Test]
    public function aCountOpensACommittedDelegatedTransactionWhenNoneIsOpen(): void
    {
        $transaction = new moodle_transaction();
        $db = $this->db('mysql', $transaction);
        $db->expects($this->once())->method('start_delegated_transaction');
        $db->method('get_field_sql')->willReturn(1);

        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DELETE FROM {t}');

        $this->assertTrue($transaction->committed);
    }

    #[Test]
    public function aCountJoinsAnOpenTransaction(): void
    {
        $db = $this->db('postgres');
        $db->method('is_transaction_started')->willReturn(true);
        $db->expects($this->never())->method('start_delegated_transaction');
        $db->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DELETE FROM {t}'));
    }

    #[Test]
    public function aFailedCountRollsBackAndRethrows(): void
    {
        $transaction = new moodle_transaction();
        $failure = new RuntimeException('boom');
        $db = $this->db('mssql', $transaction);
        $db->method('execute')->willThrowException($failure);
        $db->expects($this->once())->method('rollback_delegated_transaction')->with($transaction, $failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute('DELETE FROM {t}');
            $this->fail('No exception.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame($failure, $runtimeException);
        }

        $this->assertFalse($transaction->committed);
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
