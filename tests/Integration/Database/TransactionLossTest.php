<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Database;

use Closure;
use dml_exception;
use DomainException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\Internal\TransactionMark;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * A boundary never answers as if it had saved what the database undid, on
 * whichever engine the site runs: a real deadlock against a second Moodle
 * process, a repeated key and a change of table, each caught by the work.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
#[CoversClass(TransactionManager::class)]
#[CoversClass(TransactionMark::class)]
final class TransactionLossTest extends TestCase
{
    private const string TABLE = 'local_test_middag_loss';

    private moodle_database $db;

    private MoodleConnectionAdapter $adapter;

    /** @var list<array{resource, resource}> */
    private array $peers = [];

    private ?Throwable $failure = null;

    protected function setUp(): void
    {
        global $DB;

        $this->db = $DB;
        $this->adapter = new MoodleConnectionAdapter($DB, 'local_test');
        $this->tearDown();
        $this->db->execute('CREATE TABLE {' . self::TABLE . '} (id INTEGER NOT NULL PRIMARY KEY, v INTEGER NOT NULL)');

        foreach ([1, 2, 3] as $id) {
            $this->db->execute('INSERT INTO {' . self::TABLE . '} (id, v) VALUES (?, 0)', [$id]);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->peers as [$process, $output]) {
            stream_get_contents($output);
            proc_close($process);
        }

        $this->peers = [];

        if ($this->db->is_transaction_started()) {
            $this->db->force_transaction_rollback();
        }

        $this->db->execute('DROP TABLE IF EXISTS {' . self::TABLE . '}');
        $this->db->execute('DROP TABLE IF EXISTS {' . self::TABLE . '2}');
    }

    /**
     * @param Closure(MoodleConnectionAdapter, callable): mixed $boundary
     */
    #[Test]
    #[DataProvider('boundaries')]
    public function aCaughtDeadlockIsNeverReportedAsSaved(Closure $boundary): void
    {
        $family = $this->db->get_dbfamily();

        // This process is the one the server ends.
        if ($family === 'postgres') {
            $this->db->execute("SET deadlock_timeout = '100ms'");
        } elseif ($family === 'mssql') {
            $this->db->execute('SET DEADLOCK_PRIORITY LOW');
        }

        $lost = false;
        $work = function (MoodleConnectionAdapter $c) use (&$lost): string {
            $this->set($c, 1);
            $this->startThePeer();

            try {
                $this->set($c, 2);
            } catch (MiddagPersistenceException) {
                $lost = true;
            }

            $this->set($c, 3);

            return 'done';
        };

        $returned = $this->returns(fn (): mixed => $boundary($this->adapter, $work));
        $this->waitForThePeer();

        $this->assertTrue($lost, 'This process lost the deadlock.');
        // The first failure ends the transaction, on every engine.
        $this->assertFalse($returned);
        // Postgres goes back to the savepoint of Moodle, and ends nothing by itself.
        $this->assertSame($family !== 'postgres', str_contains((string) $this->failure?->getMessage(), 'The database ended the transaction'), (string) $this->failure?->getMessage());
        $this->assertSame([9, 9, 0], $this->values());
        $this->assertFalse($this->db->is_transaction_started());

        $boundary($this->adapter, fn (MoodleConnectionAdapter $c): int => $this->set($c, 3, 5));
        $this->assertSame([9, 9, 5], $this->values(), 'The connection can be used again.');
    }

    /**
     * @param Closure(MoodleConnectionAdapter, callable): mixed $boundary
     */
    #[Test]
    #[DataProvider('boundaries')]
    public function aCaughtRepeatedKeyEndsTheWholeTransaction(Closure $boundary): void
    {
        $returned = $this->returns(fn (): mixed => $boundary($this->adapter, function (MoodleConnectionAdapter $c): string {
            $this->set($c, 1);

            foreach ([1, 2] as $id) {
                try {
                    $c->execute('INSERT INTO {' . self::TABLE . '} (id, v) VALUES (:id, 5)', ['id' => $id]);
                    $this->fail('The key is repeated.');
                } catch (MiddagPersistenceException) {
                }

                $this->set($c, $id + 1);
            }

            return 'done';
        }));

        $this->assertFalse($returned);
        $this->assertSame([0, 0, 0], $this->values());
    }

    /**
     * @param Closure(MoodleConnectionAdapter, callable): mixed $boundary
     */
    #[Test]
    #[DataProvider('boundaries')]
    public function aWriteThatReturnsItsRowIsUndoneByACaughtFailure(Closure $boundary): void
    {
        $write = 'UPDATE {' . self::TABLE . '} SET v = 1 WHERE id = 1';
        $returning = $this->db->get_dbfamily() === 'postgres';

        $returned = $this->returns(fn (): mixed => $boundary($this->adapter, function (MoodleConnectionAdapter $c) use ($write, $returning): void {
            // Only postgres has a write that is read back in one statement here.
            $this->assertSame($returning ? ['id' => '1'] : 1, $returning ? $c->fetch($write . ' RETURNING id') : $c->execute($write));

            try {
                $c->execute('INSERT INTO {' . self::TABLE . '} (id, v) VALUES (1, 5)');
                $this->fail('The key is repeated.');
            } catch (MiddagPersistenceException) {
            }
        }));

        $this->assertFalse($returned);
        $this->assertSame([0, 0, 0], $this->values());
    }

    /**
     * @param Closure(MoodleConnectionAdapter, callable): mixed $boundary
     */
    #[Test]
    #[DataProvider('boundaries')]
    public function aChangeOfTableThatCommitsTheTransactionIsNotReportedAsDone(Closure $boundary): void
    {
        $returned = $this->returns(fn (): mixed => $boundary($this->adapter, function (MoodleConnectionAdapter $c): void {
            $this->set($c, 1);
            $c->execute('CREATE TABLE {' . self::TABLE . '2} (id INTEGER)');
        }));

        $this->assertSame($this->db->get_dbfamily() !== 'mysql', $returned, 'Only MySQL and MariaDB commit by themselves.');
        $this->assertFalse($this->db->is_transaction_started());
    }

    /**
     * @return iterable<string, array{Closure(MoodleConnectionAdapter, callable): mixed}>
     */
    public static function boundaries(): iterable
    {
        yield 'the connection adapter' => [static fn (MoodleConnectionAdapter $adapter, callable $work): mixed => $adapter->transaction($work)];

        yield 'executeAtomic()' => [static fn (MoodleConnectionAdapter $adapter, callable $work): mixed => (new TransactionManager())->executeAtomic(static fn (): mixed => $work($adapter))];

        yield 'executeGraceful()' => [static function (MoodleConnectionAdapter $adapter, callable $work): mixed {
            $result = (new TransactionManager())->executeGraceful(static fn (): mixed => $work($adapter));

            return $result instanceof Throwable ? throw $result : $result;
        }];
    }

    #[Test]
    public function aNestedBoundaryThatFailedTakesTheOuterOneWithIt(): void
    {
        $returned = $this->returns(fn (): mixed => $this->adapter->transaction(function (MoodleConnectionAdapter $c): void {
            $this->set($c, 1);
            $this->assertFalse($this->returns(fn (): mixed => $c->transaction(function (MoodleConnectionAdapter $c): void {
                $this->set($c, 2);

                // The mysql family can be made to end the transaction in one statement.
                $this->db->execute($this->db->get_dbfamily() === 'mysql' ? 'ROLLBACK' : 'INSERT INTO {' . self::TABLE . '} (id, v) VALUES (1, 5)');
            })));
        }));

        $this->assertFalse($returned);
        $this->assertSame([0, 0, 0], $this->values());
        $this->assertFalse($this->db->is_transaction_started());
    }

    #[Test]
    public function theFailureOfTheWorkReachesTheCaller(): void
    {
        $failure = new DomainException('the work failed');

        try {
            $this->adapter->transaction(function (MoodleConnectionAdapter $c) use ($failure): never {
                $this->set($c, 1);

                throw $failure;
            });
        } catch (DomainException $domainException) {
            $this->assertSame($failure, $domainException);
        }

        $this->assertSame([0, 0, 0], $this->values());
        $this->assertFalse($this->db->is_transaction_started());
    }

    private function set(MoodleConnectionAdapter $c, int $id, int $value = 1): int
    {
        return $c->execute('UPDATE {' . self::TABLE . '} SET v = :v WHERE id = :id', ['v' => $value, 'id' => $id]);
    }

    private function returns(callable $call): bool
    {
        try {
            $call();
        } catch (dml_exception|MiddagPersistenceException $failure) {
            $this->failure = $failure;

            return false;
        }

        return true;
    }

    private function startThePeer(): void
    {
        global $CFG;

        $process = proc_open([\PHP_BINARY, __DIR__ . '/Support/deadlock_peer.php', $CFG->root ?? $CFG->dirroot, self::TABLE], [1 => ['pipe', 'w'], 2 => \STDERR], $pipes);
        $this->assertIsResource($process);
        $this->peers[] = [$process, $pipes[1]];
        $this->assertSame("ready\n", fgets($pipes[1]), 'The other process started.');
        // Time for it to wait for row 1.
        usleep(500_000);
    }

    private function waitForThePeer(): void
    {
        [[$process, $output]] = $this->peers;
        $this->peers = [];
        $this->assertSame("committed\n", fgets($output), 'The other process won.');
        proc_close($process);
    }

    /**
     * @return list<int>
     */
    private function values(): array
    {
        return array_map(static fn (array $row): int => (int) $row['v'], array_values($this->adapter->fetchAll('SELECT id, v FROM {' . self::TABLE . '} WHERE id < 4 ORDER BY id')));
    }
}
