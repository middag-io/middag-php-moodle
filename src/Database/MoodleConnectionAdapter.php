<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database;

use core\exception\coding_exception;
use ddl_exception;
use dml_exception;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\SqlDialectInterface;
use Middag\Framework\Database\Enum\Capability;
use Middag\Framework\Exception\MiddagPersistenceException;
use moodle_database;
use Throwable;

/**
 * Moodle database adapter — wraps the global `$DB` (`moodle_database`) behind the
 * framework {@see ConnectionAdapterInterface} seam.
 *
 * This is the only object in the Moodle adapter that knows about `$DB`; everything
 * above it (query builders, repositories, domain) depends on the framework contract,
 * never on `$DB` directly, so the same code runs unchanged on every host.
 *
 * Records and conditions are plain assoc arrays at this boundary; Moodle DML returns
 * `stdClass` rows, so this adapter converts to/from assoc arrays. Mapping rows to
 * domain entities happens above, in repositories.
 *
 * Table names received by the record helpers are *logical* (unprefixed, unbraced):
 * Moodle's DML applies the table prefix internally, so the record helpers strip the
 * `{...}` braces the dialect emits before handing the name to `$DB`.
 *
 * `execute()` returns the number of affected rows. Only a statement whose first
 * keyword (after whitespace and comments) is INSERT, UPDATE, DELETE or WITH is
 * counted; anything else (DDL included) runs through `$DB->execute()` and returns
 * 0. A counted statement runs inside a delegated transaction (a new one when none
 * is open), and the count comes from the database family:
 *
 * - postgres: the statement runs as `WITH middag_affected AS (<sql> RETURNING 1)
 *   SELECT COUNT(*) FROM middag_affected` through `get_field_sql()`, after a
 *   trailing `;` and whitespace are trimmed (RETURNING goes on its own line, so
 *   a trailing `--` comment cannot swallow it). SQL that already starts with
 *   WITH or has a top-level RETURNING is refused; a table with a `DO INSTEAD` or
 *   `DO ALSO` rule is not supported (postgres refuses such a table in a
 *   data-modifying CTE). With a read replica configured (`dboptions`
 *   `readonly`), the write itself reaches the primary, since it runs inside a
 *   transaction, but Moodle sees a read and does not mark the table as written
 *   for the request; a later read of that table after the commit can then go
 *   to a lagging replica. List the tables a counted write touches (claim tables
 *   in particular) in `readonly['exclude_tables']`.
 * - mysql (mysqli, mariadb, auroramysql): `execute()` then `SELECT ROW_COUNT()`.
 *   Moodle's mysqli connection does not set `MYSQLI_CLIENT_FOUND_ROWS` and offers
 *   no dboption for it, so the count is changed rows, not matched rows: an UPDATE
 *   that writes the values a row already holds counts 0.
 * - mssql (sqlsrv): `execute()` then `SELECT @@ROWCOUNT AS n`.
 * - any other family (oracle on Moodle 4.5): a counted statement throws
 *   `MiddagPersistenceException` ("unsupported database family").
 *
 * MERGE and REPLACE are outside the counted set and return 0. Every failure,
 * counted or not, DDL included, is a `MiddagPersistenceException` whose
 * `previous` is Moodle's exception (`dml_exception`, `ddl_exception`, or the
 * `coding_exception` Moodle throws for a `;` in `execute()`).
 *
 * On mysql and mssql the count is read by a second query, so nothing may run in
 * between. Moodle's query log (the connection's own `dboptions` `logall`,
 * `logslow`) inserts into
 * `log_queries` right after the statement and would replace the count; with
 * `logall` a counted statement is refused, and with `logslow` it is refused when
 * the statement took long enough to be logged. Either refusal rolls back the
 * statement when this adapter opened the transaction. Inside the caller's
 * transaction a `logslow` refusal comes after the statement ran: the write
 * stays in that transaction until the caller rolls it back, which it must do
 * (or treat the count as unknown) when it catches the exception.
 *
 * @internal
 */
final readonly class MoodleConnectionAdapter implements ConnectionAdapterInterface
{
    /** The first keywords whose statement is counted. */
    private const array COUNTED = ['INSERT', 'UPDATE', 'DELETE', 'WITH'];

    /** Moodle's own margin when it compares a query time with `logslow`. */
    private const float LOGSLOW_MARGIN = 0.00001;

    private SqlDialectInterface $dialect;

    /** @var array<string, mixed> */
    private array $dboptions;

    /**
     * @param null|array<string, mixed> $dboptions the connection's database
     *                                             options; null reads them from
     *                                             `$db->export_dbconfig()`
     */
    public function __construct(
        private moodle_database $db,
        ?SqlDialectInterface $dialect = null,
        ?array $dboptions = null,
    ) {
        $this->dialect = $dialect ?? new MoodleSqlDialect($db);
        $this->dboptions = $dboptions ?? $this->connectionDboptions();
    }

    public function supports(Capability $feature): bool
    {
        return match ($feature) {
            // Moodle DML exposes start_delegated_transaction()/commit/rollback.
            Capability::Transactions => true,
            // get_recordset_sql() backs an unbuffered cursor.
            Capability::Streaming => true,
            // MySQL 5.7+/MariaDB/pgsql baselines support JSON predicates.
            Capability::JsonWhere => true,
            // No portable RETURNING across Moodle's supported engines.
            Capability::Returning => false,
            // ON CONFLICT (postgres) / ON DUPLICATE KEY UPDATE (mysql family): only
            // for the database families the dialect emits an idiom for.
            Capability::Upsert => $this->dialect instanceof MoodleSqlDialect
                ? $this->dialect->supportsUpsert()
                : true,
            // Moodle owns schema lifecycle via XMLDB/database_manager; no diffing here.
            Capability::SchemaDiff => false,
            // InnoDB / pgsql support SELECT ... FOR UPDATE / FOR SHARE.
            Capability::RowLock => true,
        };
    }

    public function dialect(): SqlDialectInterface
    {
        return $this->dialect;
    }

    public function execute(string $sql, array $params = []): int
    {
        try {
            return $this->run($sql, $params === [] ? null : $params);
        } catch (coding_exception|ddl_exception|dml_exception $exception) {
            throw new MiddagPersistenceException('SQL execute failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $record = $this->db->get_record_sql($sql, $params === [] ? null : $params);

        return $record === false ? null : (array) $record;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        // get_records_sql() keys rows by the first selected column and overwrites
        // duplicates, so read through a recordset and keep every row.
        $recordset = $this->db->get_recordset_sql($sql, $params === [] ? null : $params);
        $rows = [];

        try {
            foreach ($recordset as $row) {
                $rows[] = (array) $row;
            }
        } finally {
            $recordset->close();
        }

        return $rows;
    }

    public function transaction(callable $work): mixed
    {
        $transaction = $this->db->start_delegated_transaction();

        try {
            $result = $work($this);
            $transaction->allow_commit();

            return $result;
        } catch (Throwable $throwable) {
            $this->db->rollback_delegated_transaction($transaction, $throwable);

            throw $throwable;
        }
    }

    public function insert(string $table, array $record): int
    {
        return (int) $this->db->insert_record($this->logical($table), (object) $record);
    }

    public function update(string $table, array $record): void
    {
        $this->db->update_record($this->logical($table), (object) $record);
    }

    public function delete(string $table, array $conditions): void
    {
        if ($conditions === []) {
            // delete_records() with an empty array compiles to DELETE without WHERE
            // and wipes the table; refuse it, as the framework's own adapter does.
            throw new MiddagPersistenceException('SQL delete failed: refusing to delete all rows (empty conditions).');
        }

        $this->db->delete_records($this->logical($table), $conditions);
    }

    public function find(string $table, array $conditions): ?array
    {
        $record = $this->db->get_record($this->logical($table), $conditions);

        return $record === false ? null : (array) $record;
    }

    public function findAll(string $table, array $conditions = []): array
    {
        $records = $this->db->get_records($this->logical($table), $conditions === [] ? null : $conditions);

        return array_values(array_map(static fn ($row): array => (array) $row, $records));
    }

    public function cursor(string $sql, array $params = []): iterable
    {
        $recordset = $this->db->get_recordset_sql($sql, $params === [] ? null : $params);

        try {
            foreach ($recordset as $row) {
                yield (array) $row;
            }
        } finally {
            $recordset->close();
        }
    }

    /**
     * Whether Moodle's slow-query log writes a statement that took `$elapsed`
     * seconds: Moodle logs when `logslow < time + 0.00001`
     * (`moodle_database::query_log()`).
     *
     * @internal
     */
    public static function slowLogged(float $logslow, float $elapsed): bool
    {
        return $logslow < $elapsed + self::LOGSLOW_MARGIN;
    }

    /**
     * @param null|array<int|string, mixed> $params
     */
    private function run(string $sql, ?array $params): int
    {
        if (!\in_array($this->firstKeyword($sql), self::COUNTED, true)) {
            $this->db->execute($sql, $params);

            return 0;
        }

        $family = $this->db->get_dbfamily();
        $count = match ($family) {
            'postgres' => $this->postgresCount($sql, $params),
            'mysql' => $this->countAfter($sql, $params, 'SELECT ROW_COUNT()'),
            'mssql' => $this->countAfter($sql, $params, 'SELECT @@ROWCOUNT AS n'),
            default => throw new MiddagPersistenceException(\sprintf('SQL execute failed: unsupported database family "%s" for an affected-row count.', $family)),
        };

        return $this->inTransaction($count);
    }

    /**
     * The first keyword of a statement, upper-cased, after leading whitespace and
     * comments; '' when the statement does not start with a word.
     */
    private function firstKeyword(string $sql): string
    {
        $rest = preg_replace('~\A(?:\s+|--[^\n]*(?:\n|\z)|/\*.*?\*/)*~s', '', $sql) ?? $sql;

        return preg_match('~\A([A-Za-z]+)~', $rest, $match) === 1 ? strtoupper($match[1]) : '';
    }

    /**
     * Whether RETURNING appears outside literals, comments and parentheses.
     *
     * Literals (single-quoted, double-quoted identifiers, `$tag$` dollar quotes)
     * and comments are removed in one left-to-right pass, so a quote character
     * inside another literal or a comment cannot hide or reveal a RETURNING.
     */
    private function hasTopLevelReturning(string $sql): bool
    {
        $flat = preg_replace(
            '~\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|--[^\n]*|/\*.*?\*/|\$((?:[A-Za-z_]\w*)?)\$.*?\$\1\$~s',
            ' ',
            $sql,
        ) ?? $sql;

        do {
            $flat = preg_replace('~\([^()]*\)~', ' ', $flat, -1, $replaced) ?? $flat;
        } while ($replaced > 0);

        return preg_match('~\bRETURNING\b~i', $flat) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionDboptions(): array
    {
        $options = $this->db->export_dbconfig()->dboptions ?? null;

        return \is_array($options) ? $options : [];
    }

    /**
     * A postgres count: the statement becomes a data-modifying CTE whose rows
     * are counted by the SELECT around it.
     *
     * @param null|array<int|string, mixed> $params
     *
     * @return callable(): int
     */
    private function postgresCount(string $sql, ?array $params): callable
    {
        if ($this->firstKeyword($sql) === 'WITH' || $this->hasTopLevelReturning($sql)) {
            throw new MiddagPersistenceException('SQL execute failed: on postgres a counted statement may not start with WITH or carry its own RETURNING.');
        }

        $statement = rtrim($sql, " \t\n\r\0\x0B;");

        return fn (): int => (int) $this->db->get_field_sql(
            "WITH middag_affected AS ({$statement}\n RETURNING 1) SELECT COUNT(*) FROM middag_affected",
            $params,
        );
    }

    /**
     * A count read by a second query right after the statement (mysql, mssql).
     *
     * @param null|array<int|string, mixed> $params
     *
     * @return callable(): int
     */
    private function countAfter(string $sql, ?array $params, string $countSql): callable
    {
        if (!empty($this->dboptions['logall'])) {
            throw new MiddagPersistenceException('SQL execute failed: dboptions "logall" logs every query between the statement and its row count; the count would be wrong.');
        }

        $logslow = empty($this->dboptions['logslow']) ? null : (float) $this->dboptions['logslow'];

        return function () use ($sql, $params, $countSql, $logslow): int {
            $start = microtime(true);
            $this->db->execute($sql, $params);
            $elapsed = microtime(true) - $start;

            if ($logslow !== null && self::slowLogged($logslow, $elapsed)) {
                throw new MiddagPersistenceException(\sprintf('SQL execute failed: the statement took %.6f s, over dboptions "logslow" (%s s), so its log entry replaced the row count.', $elapsed, $logslow));
            }

            // A statement that returned rows (a WITH ... SELECT) reports -1.
            return max(0, (int) $this->db->get_field_sql($countSql));
        };
    }

    /**
     * Run a count inside the open delegated transaction, or in a new one.
     *
     * @param callable(): int $count
     */
    private function inTransaction(callable $count): int
    {
        if ($this->db->is_transaction_started()) {
            return $count();
        }

        $transaction = $this->db->start_delegated_transaction();

        try {
            $result = $count();
            $transaction->allow_commit();

            return $result;
        } catch (Throwable $throwable) {
            $this->db->rollback_delegated_transaction($transaction, $throwable);

            throw $throwable;
        }
    }

    /**
     * Strip the dialect's `{tablename}` braces back to the logical name Moodle's
     * record helpers expect (they prefix internally and reject braces).
     */
    private function logical(string $table): string
    {
        return trim($table, '{}');
    }
}
