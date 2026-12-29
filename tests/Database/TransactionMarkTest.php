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

use dml_write_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\Internal\FirstFailure;
use Middag\Moodle\Database\Internal\TransactionMark;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * What the adapter asks each database family before it commits. The real
 * engines are in tests/Integration/Database/TransactionLossTest.
 *
 * @internal
 */
#[CoversClass(TransactionMark::class)]
#[CoversClass(MoodleConnectionAdapter::class)]
final class TransactionMarkTest extends TestCase
{
    /** @var list<string> */
    private array $statements = [];

    #[Test]
    public function mysqlAsksForItsSavepoint(): void
    {
        $transaction = new moodle_transaction();
        $db = $this->db('mysql', $transaction);

        $this->assertSame('done', (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn (): string => 'done'));

        $this->assertCount(2, $this->statements);
        $this->assertMatchesRegularExpression('~^SAVEPOINT middag_[0-9a-f]{12}$~', $this->statements[0]);
        $this->assertSame('RELEASE ' . $this->statements[0], $this->statements[1]);
        $this->assertTrue($transaction->committed);
    }

    #[Test]
    public function aLostSavepointFailsTheBoundary(): void
    {
        $transaction = new moodle_transaction();
        $db = $this->db('mysql', $transaction, losesTheSavepoint: true);
        $db->expects($this->once())->method('rollback_delegated_transaction');

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn (): string => 'done');
            $this->fail('The boundary answered as if it had saved.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertStringContainsString('ended the transaction before its commit', $middagPersistenceException->getMessage());
            $this->assertInstanceOf(dml_write_exception::class, $middagPersistenceException->getPrevious());
        }

        $this->assertFalse($transaction->committed);
    }

    #[Test]
    #[DataProvider('failuresThatTheCodeCaught')]
    public function aCaughtFailureWithWhichTheServerEndedTheTransactionSaysSo(bool $ended): void
    {
        $db = $this->db('mysql', new moodle_transaction(), losesTheSavepoint: $ended);
        $failure = new MiddagPersistenceException('The database refused the statement.');

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn () => FirstFailure::keep($db, $failure));
            $this->fail('The boundary answered as if it had saved.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($ended, str_contains($middagPersistenceException->getMessage(), 'The database ended the transaction'));
            $this->assertSame($failure, $ended ? $middagPersistenceException->getPrevious() : $middagPersistenceException);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function failuresThatTheCodeCaught(): iterable
    {
        yield 'the server ended it' => [true];

        yield 'the transaction stands' => [false];
    }

    /**
     * @param array<string, mixed> $dboptions
     */
    #[Test]
    #[DataProvider('transactionOptions')]
    public function aSiteWithoutTransactionsHasNoSavepointToLose(array $dboptions, bool $fails): void
    {
        $db = $this->db('mysql', new moodle_transaction(), losesTheSavepoint: true, dboptions: $dboptions);

        if ($fails) {
            $this->expectException(MiddagPersistenceException::class);
        }

        $this->assertSame('done', (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn (): string => 'done'));
    }

    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function transactionOptions(): iterable
    {
        yield 'turned off in config.php' => [['dbtransactions' => false], false];

        yield 'turned on in config.php' => [['dbtransactions' => true], true];

        yield 'not set' => [[], true];
    }

    #[Test]
    #[DataProvider('transactionNumbers')]
    public function mssqlComparesTheNumberOfItsTransaction(string $atTheCommit, bool $committed): void
    {
        $transaction = new moodle_transaction();
        $db = $this->db('mssql', $transaction);
        $db->expects($this->exactly(2))->method('get_field_sql')->with('SELECT CURRENT_TRANSACTION_ID() AS n')->willReturnOnConsecutiveCalls('6746', $atTheCommit);

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn (): string => 'done');
        } catch (MiddagPersistenceException) {
        }

        $this->assertSame($committed, $transaction->committed);
        $this->assertSame([], $this->statements);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function transactionNumbers(): iterable
    {
        yield 'the same' => ['6746', true];

        yield 'another one, opened by the driver' => ['6791', false];
    }

    #[Test]
    public function postgresMovesItsSavepointAfterACountedWriteInsideATransaction(): void
    {
        $db = $this->db('postgres', new moodle_transaction());
        $db->method('is_transaction_started')->willReturn(true);
        $db->method('get_field_sql')->willReturn(1);

        $this->assertSame(1, (new MoodleConnectionAdapter($db, 'local_test'))->execute('DELETE FROM {t}'));
        $this->assertSame(['SELECT 1'], $this->statements);
    }

    #[Test]
    public function whatFollowsALostTransactionIsHeldInANewOne(): void
    {
        $db = $this->db('mysql', new moodle_transaction(), losesTheSavepoint: true);
        $db->method('is_transaction_started')->willReturn(true);
        $failure = new dml_write_exception('deadlock');
        $db->method('insert_record')->willThrowException($failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->insert('t', ['v' => 1]);
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }

        $this->assertSame('START TRANSACTION', end($this->statements));
    }

    #[Test]
    #[DataProvider('engines')]
    public function theEngineSaysIfMoodleOpensTransactions(string $engine, bool $fails): void
    {
        $db = new class($engine) extends moodle_database {
            public function __construct(private readonly string $engine) {}

            public function get_dbfamily(): string
            {
                return 'mysql';
            }

            public function get_dbengine(): string
            {
                return $this->engine;
            }

            public function execute($sql, ?array $params = null): bool
            {
                return str_starts_with((string) $sql, 'RELEASE') ? throw new dml_write_exception('SAVEPOINT does not exist') : true;
            }
        };

        if ($fails) {
            $this->expectException(MiddagPersistenceException::class);
        }

        $this->assertSame('done', (new MoodleConnectionAdapter($db, 'local_test', null, []))->transaction(static fn (): string => 'done'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB', true];

        yield 'MyISAM' => ['MyISAM', false];
    }

    #[Test]
    #[DataProvider('refusedStatements')]
    public function theFirstFailureReachesTheCallerWhenTheConnectionIsGone(string $refused): void
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_dbfamily')->willReturn('mysql');
        $db->method('export_dbconfig')->willReturn(new stdClass());
        $db->method('is_transaction_started')->willReturn(true);
        $db->method('execute')->willReturnCallback(static fn (string $sql): bool => str_starts_with($sql, 'RELEASE') || str_starts_with($sql, $refused)
            ? throw new dml_write_exception('gone away')
            : true);
        $failure = new dml_write_exception('the first one');
        $db->method('delete_records')->willThrowException($failure);

        try {
            (new MoodleConnectionAdapter($db, 'local_test'))->delete('t', ['id' => 1]);
            $this->fail('No exception.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertSame($failure, $middagPersistenceException->getPrevious());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function refusedStatements(): iterable
    {
        yield 'at the savepoint' => ['SAVEPOINT'];

        yield 'at the new transaction' => ['START TRANSACTION'];
    }

    #[Test]
    public function aTransactionThatMoodleLeavesOpenIsRolledBack(): void
    {
        $db = $this->db('mysql', new moodle_transaction(), losesTheSavepoint: true);
        // Closed before the boundary, and left open after Moodle's own rollback failed.
        $db->method('is_transaction_started')->willReturnOnConsecutiveCalls(false, true);
        $db->method('rollback_delegated_transaction')->willThrowException(new dml_write_exception('no transaction'));
        $db->expects($this->once())->method('force_transaction_rollback');

        $this->expectException(MiddagPersistenceException::class);

        (new MoodleConnectionAdapter($db, 'local_test'))->transaction(static fn (): string => 'done');
    }

    /**
     * @param array<string, mixed> $dboptions
     *
     * @return MockObject&moodle_database
     */
    private function db(string $family, moodle_transaction $transaction, bool $losesTheSavepoint = false, array $dboptions = []): MockObject
    {
        $config = new stdClass();
        $config->dboptions = $dboptions;

        $db = $this->createMock(moodle_database::class);
        $db->method('get_dbfamily')->willReturn($family);
        $db->method('export_dbconfig')->willReturn($config);
        $db->method('start_delegated_transaction')->willReturn($transaction);
        $db->method('execute')->willReturnCallback(function (string $sql) use ($losesTheSavepoint): bool {
            $this->statements[] = $sql;

            if ($losesTheSavepoint && str_starts_with($sql, 'RELEASE')) {
                throw new dml_write_exception('SAVEPOINT does not exist');
            }

            return true;
        });

        return $db;
    }
}
