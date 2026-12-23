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

use FilesystemIterator;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use moodle_database;
use moodle_transaction;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * MDL-028 item 37: there is no after-commit hook. Moodle's delegated
 * transactions offer none, and the adapter adds none: a side effect run
 * inside `transaction()` happens at once and stays done even when the outer
 * transaction rolls back. A consumer that needs "only after commit", for a mail
 * or an HTTP call, acts after its own transaction returns. A queued message is
 * a row of the same database and goes inside it
 * (`tests/Integration/QueuedInsideTransactionTest.php`).
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
#[CoversClass(TransactionManager::class)]
final class NoAfterCommitTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../src';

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

    #[Test]
    public function srcDeclaresNoAfterCommitHook(): void
    {
        $root = (string) realpath(self::SRC);
        $hooks = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            foreach (PhpToken::tokenize((string) file_get_contents($file->getPathname())) as $token) {
                if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    continue;
                }

                if (preg_match('/(after|on|post|when|until)_?commit/i', $token->text) === 1) {
                    $hooks[] = sprintf('%s:%d %s', substr($file->getPathname(), strlen($root) + 1), $token->line, $token->text);
                }
            }
        }

        self::assertSame([], $hooks, "src/ names an after-commit hook (MDL-028 item 37):\n" . implode("\n", $hooks));
    }
}
