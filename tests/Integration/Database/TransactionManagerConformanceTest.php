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

use Closure;
use Middag\Framework\Database\Conformance\TransactionManagerConformanceTestCase;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's transaction manager kit over the site's `$DB`.
 *
 * @internal
 */
#[CoversClass(TransactionManager::class)]
#[CoversClass(AfterCommit::class)]
final class TransactionManagerConformanceTest extends TransactionManagerConformanceTestCase
{
    private const string TABLE = 'middag_kit_after';

    private string $log = '';

    private string $previousLog = '';

    protected function tearDown(): void
    {
        global $DB;

        if ($this->log !== '') {
            ini_set('error_log', $this->previousLog);
            unlink($this->log);
            $this->log = '';
        }

        if ($DB->is_transaction_started()) {
            $DB->force_transaction_rollback();
        }

        $DB->execute('DROP TABLE IF EXISTS {' . self::TABLE . '}');
    }

    protected function createManager(): TransactionManagerInterface
    {
        global $DB;

        $this->tearDown();
        $DB->execute('CREATE TABLE {' . self::TABLE . '} (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(50) NOT NULL)');

        $this->log = (string) tempnam(sys_get_temp_dir(), 'after');
        $this->previousLog = (string) ini_set('error_log', $this->log);

        return new TransactionManager();
    }

    protected function loggedFailures(): int
    {
        return substr_count((string) file_get_contents($this->log), 'A work that ran after the commit failed');
    }

    protected function save(string $name): void
    {
        global $DB;

        $DB->execute('INSERT INTO {' . self::TABLE . '} (id, name) VALUES (?, ?)', [$DB->count_records(self::TABLE) + 1, $name]);
    }

    protected function saved(): array
    {
        global $DB;

        return array_values($DB->get_fieldset_sql('SELECT name FROM {' . self::TABLE . '} ORDER BY id'));
    }

    protected function inATransactionOfTheConnection(callable $operation): void
    {
        global $DB;

        (new MoodleConnectionAdapter($DB, 'local_test'))->transaction(static fn (): mixed => $operation());
    }

    protected function openATransactionOutside(): Closure
    {
        global $DB;

        $transaction = $DB->start_delegated_transaction();

        return static function () use ($transaction): void {
            $transaction->allow_commit();
        };
    }
}
