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

use Closure;
use Error;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Database\Internal\FirstFailure;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use moodle_exception;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Test TransactionManager.
 *
 * Maps atomic/graceful operations over Moodle delegated transactions. The global
 * $DB (mocked moodle_database) supplies the transaction handle and, for graceful
 * mode, is_transaction_started(). Rollback-that-throws is emulated with a spy.
 *
 * @internal
 */
#[CoversClass(TransactionManager::class)]
#[CoversClass(AfterCommit::class)]
#[CoversClass(FirstFailure::class)]
final class TransactionManagerCoverageTest extends TestCase
{
    private MockObject&moodle_database $db;

    private TransactionManager $manager;

    private mixed $prevDb;

    protected function setUp(): void
    {
        $this->db = $this->createMock(moodle_database::class);
        $this->manager = new TransactionManager();
        $this->prevDb = $GLOBALS['DB'] ?? null;
        $GLOBALS['DB'] = $this->db;
    }

    protected function tearDown(): void
    {
        $GLOBALS['DB'] = $this->prevDb;
    }

    // --- afterCommit ----------------------------------------------------

    #[Test]
    public function theWorkRunsAfterTheCommitAndNeverAfterARollback(): void
    {
        $this->db->method('start_delegated_transaction')->willReturnCallback(static fn (): moodle_transaction => new moodle_transaction());
        $steps = [];
        $step = static function (string $name) use (&$steps): Closure {
            return static function () use (&$steps, $name): void {
                $steps[] = $name;
            };
        };

        $this->manager->executeAtomic(function () use ($step, &$steps): void {
            $this->manager->afterCommit($step('after'));
            $steps[] = 'inside';
        });

        try {
            $this->manager->executeAtomic(function () use ($step): never {
                $this->manager->afterCommit($step('lost'));

                throw new RuntimeException('undone');
            });
        } catch (RuntimeException) {
        }

        $this->manager->afterCommit($step('now'));

        self::assertSame(['inside', 'after', 'now'], $steps);
    }

    #[Test]
    public function aCaughtInnerFailureIsWhatTheOutermostBoundaryGivesBack(): void
    {
        $started = 0;
        $this->db->method('start_delegated_transaction')->willReturnCallback(static function () use (&$started): moodle_transaction {
            ++$started;

            return new moodle_transaction();
        });
        $this->db->method('is_transaction_started')->willReturnCallback(static function () use (&$started): bool {
            return $started > 0 && $started < 2;
        });
        $failure = new RuntimeException('inner');

        $returned = $this->manager->executeGraceful(function () use ($failure): string {
            try {
                $this->manager->executeAtomic(static fn (): never => throw $failure);
            } catch (RuntimeException) {
                // Caught, and the transaction is over all the same.
            }

            return 'went on';
        });

        self::assertSame($failure, $returned);
    }

    #[Test]
    public function inATransactionOfSomeoneElseTheWorkDoesNotRun(): void
    {
        $this->db->method('is_transaction_started')->willReturn(true);
        $this->db->method('start_delegated_transaction')->willReturnCallback(static fn (): moodle_transaction => new moodle_transaction());
        $log = tempnam(sys_get_temp_dir(), 'log');
        $previous = ini_set('error_log', (string) $log);
        $ran = false;
        $work = static function () use (&$ran): void {
            $ran = true;
        };

        $this->manager->afterCommit($work);
        $this->manager->executeAtomic(function () use ($work): void {
            $this->manager->afterCommit($work);
        });

        ini_set('error_log', (string) $previous);
        unlink((string) $log);
        self::assertFalse($ran);
    }

    // --- executeAtomic --------------------------------------------------

    #[Test]
    public function atomicCommitsAndReturnsResult(): void
    {
        $txn = new moodle_transaction();
        $this->db->method('start_delegated_transaction')->willReturn($txn);

        $result = $this->manager->executeAtomic(static fn (): int => 99);

        $this->assertSame(99, $result);
        $this->assertTrue($txn->committed);
    }

    #[Test]
    public function atomicRollsBackWithTheExceptionAndRethrows(): void
    {
        $txn = new moodle_transaction();
        $this->db->method('start_delegated_transaction')->willReturn($txn);
        $boom = new RuntimeException('atomic boom');

        try {
            $this->manager->executeAtomic(static function () use ($boom): never {
                throw $boom;
            });
            $this->fail('expected rethrow');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame($boom, $runtimeException);
            $this->assertSame($boom, $txn->rolledback);
        }
    }

    #[Test]
    public function atomicWrapsNonExceptionThrowableForRollbackButRethrowsOriginal(): void
    {
        $txn = new moodle_transaction();
        $this->db->method('start_delegated_transaction')->willReturn($txn);

        $this->expectException(Error::class);

        $this->manager->executeAtomic(static function (): never {
            throw new Error('fatal-ish');
        });
    }

    #[Test]
    public function atomicRollsBackWithAMoodleExceptionForANonExceptionThrowable(): void
    {
        // moodle_transaction::rollback() takes an Exception, so an Error is
        // wrapped in a moodle_exception built with the arguments every
        // supported Moodle version accepts. The original Error is rethrown.
        $txn = new moodle_transaction();
        $this->db->method('start_delegated_transaction')->willReturn($txn);
        $error = new Error('fatal-ish');

        try {
            $this->manager->executeAtomic(static function () use ($error): never {
                throw $error;
            });
            $this->fail('expected rethrow');
        } catch (Error $caught) {
            $this->assertSame($error, $caught);
            $this->assertInstanceOf(moodle_exception::class, $txn->rolledback);
            $this->assertSame('dmltransactionexception', $txn->rolledback->getMessage());
        }
    }

    #[Test]
    public function atomicSuppressesRollbackFailureAndRethrowsOriginal(): void
    {
        $this->db->method('start_delegated_transaction')->willReturn($this->throwingRollbackTransaction());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('original');

        $this->manager->executeAtomic(static function (): never {
            throw new RuntimeException('original');
        });
    }

    // --- executeGraceful ------------------------------------------------

    #[Test]
    public function gracefulCommitsAndReturnsResult(): void
    {
        $txn = new moodle_transaction();
        $this->db->method('start_delegated_transaction')->willReturn($txn);

        $this->assertSame('ok', $this->manager->executeGraceful(static fn (): string => 'ok'));
        $this->assertTrue($txn->committed);
    }

    #[Test]
    public function gracefulRethrowsWhenTransactionStillOpen(): void
    {
        $this->db->method('start_delegated_transaction')->willReturn(new moodle_transaction());
        $this->db->method('is_transaction_started')->willReturn(true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nested');

        $this->manager->executeGraceful(static function (): never {
            throw new RuntimeException('nested');
        });
    }

    #[Test]
    public function gracefulReturnsThrowableWhenTransactionFullyUnwound(): void
    {
        $this->db->method('start_delegated_transaction')->willReturn(new moodle_transaction());
        $this->db->method('is_transaction_started')->willReturn(false);
        $boom = new RuntimeException('swallowed');

        $result = $this->manager->executeGraceful(static function () use ($boom): never {
            throw $boom;
        });

        $this->assertSame($boom, $result);
    }

    #[Test]
    public function gracefulWrapsNonExceptionThrowableAndSwallowsWhenUnwound(): void
    {
        $this->db->method('start_delegated_transaction')->willReturn($this->throwingRollbackTransaction());
        $this->db->method('is_transaction_started')->willReturn(false);

        $result = $this->manager->executeGraceful(static function (): never {
            throw new Error('fatal-ish');
        });

        $this->assertInstanceOf(Error::class, $result);
    }

    #[Test]
    public function implementsTransactionManagerInterface(): void
    {
        $this->assertInstanceOf(TransactionManagerInterface::class, $this->manager);
    }

    private function throwingRollbackTransaction(): moodle_transaction
    {
        return new class extends moodle_transaction {
            public function rollback($e): void
            {
                throw new RuntimeException('moodle forced rollback');
            }
        };
    }
}
