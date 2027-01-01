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

use dml_exception;
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * A commit that the database refuses is an error of the library, with no text of
 * the database in the message (DB-09). PostgreSQL checks a deferred key only at
 * the commit, so the engines workflow leaves this group out on the others.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
#[CoversClass(TransactionManager::class)]
#[Group('postgres-only')]
final class RefusedCommitTest extends TestCase
{
    private const string TABLE = 'middag_kit_deferred';

    private moodle_database $db;

    protected function setUp(): void
    {
        global $DB;
        $this->db = $DB;

        if ($DB->get_dbfamily() !== 'postgres') {
            self::markTestSkipped('Only PostgreSQL leaves a check for the commit.');
        }

        $this->drop();
        $DB->execute('CREATE TABLE {' . self::TABLE . '} (id INTEGER NOT NULL PRIMARY KEY, email VARCHAR(50) UNIQUE DEFERRABLE INITIALLY DEFERRED, parent INTEGER REFERENCES {' . self::TABLE . '} (id) DEFERRABLE INITIALLY DEFERRED)');
    }

    protected function tearDown(): void
    {
        if ($this->db->get_dbfamily() === 'postgres') {
            $this->drop();
        }
    }

    #[Test]
    public function theConnectionGivesOurError(): void
    {
        $this->assertOurs(fn (callable $work): mixed => (new MoodleConnectionAdapter($this->db, 'local_fixtureone'))->transaction($work));
    }

    #[Test]
    public function theTransactionManagerGivesOurError(): void
    {
        $this->assertOurs(static fn (callable $work): mixed => (new TransactionManager())->executeAtomic($work));
        $this->assertOurs(static function (callable $work): never {
            $failure = (new TransactionManager())->executeGraceful($work);
            self::assertInstanceOf(Throwable::class, $failure);

            throw $failure;
        });
    }

    #[Test]
    public function aWriteWithNoTransactionAroundItGivesOurErrorAndLeavesNoneOpen(): void
    {
        $connection = new MoodleConnectionAdapter($this->db, 'local_fixtureone');
        $write = 'INSERT INTO {' . self::TABLE . '} (id, email) VALUES (:id, :email)';
        $connection->execute($write, ['id' => 1, 'email' => 'ana@example.org']);

        try {
            $connection->execute($write, ['id' => 2, 'email' => 'ana@example.org']);
            self::fail('The commit was not refused.');
        } catch (MiddagDuplicateRecordException $failure) {
            self::assertInstanceOf(dml_exception::class, $failure->getPrevious());
            self::assertStringNotContainsString('ana', $failure->getMessage());
        }

        self::assertFalse($this->db->is_transaction_started());
        self::assertSame(1, $this->db->count_records(self::TABLE));

        $ran = false;
        $connection->transaction(static function () use ($connection, $write, &$ran): void {
            $connection->execute($write, ['id' => 3, 'email' => 'bia@example.org']);
            (new TransactionManager())->afterCommit(static function () use (&$ran): void {
                $ran = true;
            });
        });
        self::assertTrue($ran, 'the next transaction ends as any other');
    }

    /**
     * @param callable(callable(): void): mixed $boundary
     */
    private function assertOurs(callable $boundary): void
    {
        foreach ([MiddagPersistenceException::class => [null, 99], MiddagDuplicateRecordException::class => ['ana@example.org', null]] as $type => [$email, $parent]) {
            try {
                $boundary(function () use ($email, $parent): void {
                    $this->db->execute('INSERT INTO {' . self::TABLE . '} (id, email, parent) VALUES (1, ?, ?)', [$email, $parent]);
                    $this->db->execute('INSERT INTO {' . self::TABLE . '} (id, email, parent) VALUES (2, ?, ?)', [$email, $parent]);
                });
                self::fail('The commit was not refused.');
            } catch (Throwable $failure) {
                self::assertSame($type, $failure::class, $failure->getMessage());
                self::assertInstanceOf(dml_exception::class, $failure->getPrevious());
                self::assertStringNotContainsString('ana', $failure->getMessage());
            }

            self::assertFalse($this->db->is_transaction_started());
            self::assertSame(0, $this->db->count_records(self::TABLE));
        }
    }

    private function drop(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS {' . self::TABLE . '}');
    }
}
