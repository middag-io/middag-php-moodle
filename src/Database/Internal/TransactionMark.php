<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database\Internal;

use Middag\Framework\Exception\MiddagPersistenceException;
use moodle_database;
use Throwable;

/**
 * Tells whether the database still has the transaction that a boundary opened.
 *
 * Moodle keeps its transactions in PHP and does not ask the server. MySQL and
 * SQL Server end the whole transaction on their own when it loses a deadlock,
 * and MySQL also commits it before a change of table. Moodle's commit then
 * succeeds on nothing, and the caller reads as saved what is gone.
 *
 * On the mysql family the mark is a savepoint: it is gone with its transaction.
 * On mssql it is the number of the transaction: Microsoft's driver opens
 * another one after a deadlock, so the count of open ones does not change. On
 * postgres there is nothing to ask: Moodle puts a savepoint after each write,
 * a failed statement goes back to it, and the server refuses the commit of a
 * transaction it ended.
 *
 * It only looks: it repeats nothing and gives back nothing.
 *
 * @internal
 */
final readonly class TransactionMark
{
    /** The engines on which Moodle opens a transaction (`mysqli_native_moodle_database::transactions_supported()`). */
    private const array TRANSACTIONAL_ENGINES = ['InnoDB', 'INNOBASE', 'BDB', 'XtraDB', 'Aria', 'Falcon'];

    /**
     * @param null|string $savepoint the savepoint of the mysql family
     * @param null|string $number    the number of the transaction on mssql
     */
    private function __construct(private moodle_database $db, private ?string $savepoint = null, private ?string $number = null) {}

    /**
     * Call it right after the transaction, or a nested one, starts.
     */
    public static function place(moodle_database $db): self
    {
        $family = $db->get_dbfamily();

        if ($family === 'mssql') {
            return new self($db, number: self::number($db));
        }

        if ($family !== 'mysql') {
            return new self($db);
        }

        $savepoint = 'middag_' . bin2hex(random_bytes(6));
        $db->execute('SAVEPOINT ' . $savepoint);

        return new self($db, $savepoint);
    }

    /**
     * Call it right before the commit.
     *
     * @throws MiddagPersistenceException when the server ended the transaction in between
     */
    public function assertStands(): void
    {
        $previous = null;

        try {
            $stands = match (true) {
                $this->savepoint !== null => $this->db->execute('RELEASE SAVEPOINT ' . $this->savepoint),
                $this->number !== null => self::number($this->db) === $this->number,
                default => true,
            };
        } catch (Throwable $throwable) {
            $stands = !self::opensTransactions($this->db);
            $previous = $throwable;
        }

        if (!$stands) {
            throw new MiddagPersistenceException('The database ended the transaction before its commit, so part or all of its work is not saved. A lost deadlock or, on MySQL, a change of table inside the transaction does this.', 0, $previous);
        }
    }

    /**
     * What the caller hears of a transaction with a failed statement: that the
     * server ended it, when it did, as in a lost deadlock, and the failure
     * itself otherwise. On postgres the server ends nothing: it goes back to the
     * savepoint of Moodle.
     */
    public function explain(Throwable $failure): Throwable
    {
        try {
            $this->assertStands();
        } catch (MiddagPersistenceException $ended) {
            return new MiddagPersistenceException($ended->getMessage(), 0, $failure);
        }

        return $failure;
    }

    /**
     * After a failed statement on the mysql family: when the server ended the
     * transaction, open another one, so that what the caller still writes is
     * undone with the boundary instead of being saved alone. The mark is not
     * there, so {@see self::assertStands()} throws all the same.
     */
    public static function holdWhatFollows(moodle_database $db): void
    {
        if (!$db->is_transaction_started() || $db->get_dbfamily() !== 'mysql') {
            return;
        }

        try {
            $mark = self::place($db);
        } catch (Throwable) {
            // The connection is gone, and nothing else is written.
            return;
        }

        try {
            $mark->assertStands();
        } catch (MiddagPersistenceException) {
            try {
                $db->execute('START TRANSACTION');
            } catch (Throwable) {
                // The caller needs the first failure.
            }
        }
    }

    private static function number(moodle_database $db): string
    {
        return (string) $db->get_field_sql('SELECT CURRENT_TRANSACTION_ID() AS n');
    }

    private static function opensTransactions(moodle_database $db): bool
    {
        $option = $db->export_dbconfig()->dboptions['dbtransactions'] ?? null;

        if ($option !== null) {
            return (bool) $option;
        }

        return !method_exists($db, 'get_dbengine') || \in_array($db->get_dbengine(), self::TRANSACTIONAL_ENGINES, true);
    }
}
