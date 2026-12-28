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

use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * MDL-028 item 37: a side effect done directly inside `transaction()` happens
 * at once and stays done even when the outer transaction rolls back. What has
 * to wait for the commit goes in `TransactionManager::afterCommit()`.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
#[CoversClass(TransactionManager::class)]
final class NoAfterCommitTest extends TestCase
{
    private mixed $previousDb;

    protected function setUp(): void
    {
        $this->previousDb = $GLOBALS['DB'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['DB'] = $this->previousDb;
    }

    #[Test]
    public function aSideEffectInsideTransactionRunsEvenWhenTheOuterTransactionRollsBack(): void
    {
        $db = new class extends moodle_database {
            /** @var list<moodle_transaction> */
            public array $started = [];

            /** @var list<moodle_transaction> */
            public array $rolledBack = [];

            public function start_delegated_transaction()
            {
                return $this->started[] = new moodle_transaction();
            }

            public function rollback_delegated_transaction($transaction, $e): void
            {
                $this->rolledBack[] = $transaction;
            }
        };
        $GLOBALS['DB'] = $db;

        $connection = new MoodleConnectionAdapter($db, 'local_test');
        $sideEffects = [];
        $failure = new RuntimeException('outer work fails after the inner transaction');

        try {
            (new TransactionManager())->executeAtomic(static function () use ($connection, &$sideEffects, $failure): never {
                $connection->transaction(static function () use (&$sideEffects): void {
                    $sideEffects[] = 'mail sent';
                });

                // The inner transaction returned: its side effect already ran.
                self::assertSame(['mail sent'], $sideEffects);

                throw $failure;
            });
            self::fail('the outer failure must be rethrown');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        [$outer, $inner] = $db->started;
        self::assertTrue($inner->committed, 'the inner transaction allowed its commit');
        self::assertSame($failure, $outer->rolledback, 'the outer transaction rolled back');
        self::assertSame(['mail sent'], $sideEffects, 'the side effect is not deferred to, nor undone by, the outer commit');
    }
}
