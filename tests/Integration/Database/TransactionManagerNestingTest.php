<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Database;

use dml_transaction_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins Moodle's nested boundary on the site's `$DB`: there is no savepoint.
 * An inner failure rethrows the same Throwable and dooms the enclosing
 * delegated transaction: the outer boundary gives that first failure back and
 * nothing either boundary wrote is kept.
 *
 * @internal
 */
#[CoversClass(TransactionManager::class)]
final class TransactionManagerNestingTest extends TestCase
{
    private const string TABLE = 'middag_kit_txn';

    private moodle_database $db;

    private TransactionManager $manager;

    protected function setUp(): void
    {
        global $DB;

        $this->db = $DB;
        $this->manager = new TransactionManager();
        $this->tearDown();
        $this->db->execute('CREATE TABLE {' . self::TABLE . '} (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(50) NOT NULL)');
    }

    protected function tearDown(): void
    {
        if ($this->db->is_transaction_started()) {
            $this->db->force_transaction_rollback();
        }

        $this->db->execute('DROP TABLE IF EXISTS {' . self::TABLE . '}');
    }

    #[Test]
    public function anInnerAtomicFailureRethrowsTheSameThrowable(): void
    {
        $boom = new RuntimeException('inner');
        $caught = null;

        try {
            $this->manager->executeAtomic(function () use ($boom, &$caught): void {
                try {
                    $this->manager->executeAtomic(static function () use ($boom): never {
                        throw $boom;
                    });
                } catch (RuntimeException $runtimeException) {
                    $caught = $runtimeException;
                }
            });
        } catch (RuntimeException) {
            // The first failure, at the end of the outer boundary; pinned by the next test.
        }

        $this->assertSame($boom, $caught);
    }

    #[Test]
    public function anInnerRollbackDoomsTheOuterCommitAndKeepsNothing(): void
    {
        try {
            $this->manager->executeAtomic(function (): void {
                $this->insert(1, 'outer');

                try {
                    $this->manager->executeAtomic(function (): never {
                        $this->insert(2, 'inner');

                        throw new RuntimeException('inner');
                    });
                } catch (RuntimeException) {
                    // A caller that swallows the inner failure cannot save the outer work.
                }

                $this->insert(3, 'after');
            });
            $this->fail('The outer boundary committed after an inner rollback.');
        } catch (RuntimeException $first) {
            $this->assertSame('inner', $first->getMessage(), 'The first failure is what the caller gets.');
        }

        $this->assertFalse($this->db->is_transaction_started(), 'The outermost boundary leaves no transaction open after a doomed commit.');

        $this->assertSame(0, $this->db->count_records(self::TABLE), 'No savepoint: neither the inner nor the outer write is kept.');
    }

    #[Test]
    public function anInnerGracefulFailureRethrowsAndDoomsTheOuterCommit(): void
    {
        $boom = new RuntimeException('inner graceful');
        $returned = null;

        try {
            $this->manager->executeAtomic(function () use ($boom, &$returned): void {
                $this->insert(1, 'outer');

                try {
                    $returned = $this->manager->executeGraceful(static function () use ($boom): never {
                        throw $boom;
                    });
                } catch (RuntimeException $runtimeException) {
                    $this->assertSame($boom, $runtimeException, 'Inside an open boundary the graceful call rethrows.');
                }
            });
            $this->fail('The outer boundary committed after an inner rollback.');
        } catch (RuntimeException $first) {
            // Doomed, as with an atomic inner boundary.
            $this->assertSame($boom, $first);
        }

        $this->assertFalse($this->db->is_transaction_started(), 'The outermost boundary leaves no transaction open after a doomed commit.');

        $this->assertNull($returned, 'A nested graceful boundary never returns the Throwable.');
        $this->assertSame(0, $this->db->count_records(self::TABLE));
    }

    #[Test]
    public function aDoomedOutermostGracefulBoundaryReturnsTheCommitFailure(): void
    {
        $result = $this->manager->executeGraceful(function (): string {
            $this->insert(1, 'outer');

            try {
                $this->manager->executeAtomic(static function (): never {
                    throw new RuntimeException('inner');
                });
            } catch (RuntimeException) {
                // Swallowed: the outer commit is refused all the same.
            }

            return 'unreached';
        });

        $this->assertInstanceOf(RuntimeException::class, $result);
        $this->assertSame('inner', $result->getMessage());
        $this->assertFalse($this->db->is_transaction_started(), 'The outermost boundary leaves no transaction open.');
        $this->assertSame(0, $this->db->count_records(self::TABLE));
    }

    #[Test]
    public function aFailingBoundaryLeavesTheCallersOwnTransactionOpen(): void
    {
        $outer = $this->db->start_delegated_transaction();
        $boom = new RuntimeException('inside the caller transaction');

        try {
            $this->manager->executeAtomic(static function () use ($boom): never {
                throw $boom;
            });
            $this->fail('The failure was not rethrown.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame($boom, $runtimeException);
        }

        // Not the outermost boundary: it closes nothing it did not open.
        $this->assertTrue($this->db->is_transaction_started());
        $this->assertFalse($outer->is_disposed());

        $this->db->force_transaction_rollback();
    }

    #[Test]
    public function aLeakedInnerTransactionFailsTheCommitAndLeavesNoTransaction(): void
    {
        try {
            $this->manager->executeAtomic(function (): void {
                $this->insert(1, 'outer');
                // Started and never committed or rolled back.
                $this->db->start_delegated_transaction();
            });
            $this->fail('The outer boundary committed over a leaked inner transaction.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertInstanceOf(dml_transaction_exception::class, $middagPersistenceException->getPrevious());
        }

        $this->assertFalse($this->db->is_transaction_started(), 'The outermost boundary leaves no transaction open.');
        $this->assertSame(0, $this->db->count_records(self::TABLE));
    }

    private function insert(int $id, string $name): void
    {
        $this->db->execute('INSERT INTO {' . self::TABLE . '} (id, name) VALUES (?, ?)', [$id, $name]);
    }
}
