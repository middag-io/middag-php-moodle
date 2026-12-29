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
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\Internal\FirstFailure;
use Middag\Moodle\Database\Internal\TransactionMark;
use moodle_database;
use moodle_recordset;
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
 * Table names received by the record helpers are *logical*, as the query builder
 * passes them: the record helpers map the name through the dialect, which adds
 * the plugin's component prefix, and hand `$DB` the physical name without the
 * `{...}` braces (Moodle's record helpers add the site prefix themselves).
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
 *   a trailing `--` comment cannot swallow it). Inside a transaction a
 *   `SELECT 1` through `execute()` follows, so that Moodle moves its savepoint
 *   past the write. SQL that already starts with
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
 * - mssql (sqlsrv): `execute()` then `SELECT @@ROWCOUNT AS n`; an upsert the
 *   dialect wrote runs as a MERGE batch that selects its own count.
 *
 * On mssql the adapter also finishes the T-SQL the dialect appends before a
 * read runs: see forRead() and mergeBatch() (MDL-028, item 44).
 * - any other family (oracle on Moodle 4.5): a counted statement throws
 *   `MiddagPersistenceException` ("unsupported database family").
 *
 * MERGE and REPLACE are outside the counted set and return 0. Every failure,
 * of a read or a write, counted or not, DDL included, is a
 * `MiddagPersistenceException` with no text of the database in its message,
 * whose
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
 * `transaction()` asks the database, right before the commit, whether the
 * transaction is still there ({@see TransactionMark}), and throws when the
 * server ended it. A failure that the work caught and that undid only its own
 * statement, such as a repeated key, changes nothing: the rest is saved, as in
 * Moodle. Limit, on the mysql family: after a deadlock in a statement that ran
 * through `$DB` and not through this adapter, what the work writes next can be
 * saved alone; `transaction()` still throws.
 *
 * @internal
 */
final readonly class MoodleConnectionAdapter implements ConnectionAdapterInterface
{
    /** The first keywords whose statement is counted. */
    private const array COUNTED = ['INSERT', 'UPDATE', 'DELETE', 'WITH'];

    /**
     * Literals and comments, matched left to right: an `E'...'` string with
     * backslash escapes, a standard string, a double-quoted identifier, a line
     * or block comment, and a `$tag$` dollar quote.
     */
    private const string LITERALS = '~(?<!\w)[Ee]\'(?:[^\'\\\]|\\\.|\'\')*\'|\'(?:[^\']|\'\')*\'|"(?:[^"]|"")*"|--[^\n]*|/\*.*?\*/|\$((?:[A-Za-z_]\w*)?)\$.*?\$\1\$~s';

    /**
     * The mssql lock hint the dialect appends to a SELECT: at the very end, or
     * followed only by the pagination. A hint anywhere else was placed by hand
     * and runs as written.
     */
    private const string MSSQL_LOCK = '~\s+WITH \((UPDLOCK|HOLDLOCK), ROWLOCK\)(?=(?:\s+OFFSET \d+ ROWS(?: FETCH NEXT \d+ ROWS ONLY)?)?\s*\z)~';

    /** The mssql pagination the dialect appends to a SELECT. */
    private const string MSSQL_PAGE = '~\s+OFFSET \d+ ROWS(?: FETCH NEXT (\d+) ROWS ONLY)?\s*\z~';

    /** The upsert the dialect writes, run as a MERGE on mssql. */
    private const string MSSQL_UPSERT = '~\A\s*INSERT\s+INTO\s+(\{\w+\})\s*\(\s*(\w+(?:\s*,\s*\w+)*)\s*\)\s*VALUES\s*(.+?)\s+ON CONFLICT \((\w+(?:, \w+)*)\) DO (?:NOTHING|UPDATE SET (\w+ = excluded\.\w+(?:, \w+ = excluded\.\w+)*))\s*\z~s';

    /** The table and the columns of an INSERT that names them. */
    private const string INSERT_COLUMNS = '~\A\s*INSERT\s+(?:IGNORE\s+)?INTO\s+\{(\w+)\}\s*\(([^()]+)\)\s*(?:VALUES|SELECT|WITH|OUTPUT)\b~i';

    /** Words that end a table reference instead of naming its alias. */
    private const string NOT_AN_ALIAS = 'AS|WHERE|JOIN|INNER|LEFT|RIGHT|FULL|CROSS|OUTER|APPLY|ORDER|GROUP|HAVING|UNION|EXCEPT|INTERSECT|OFFSET|ON|WITH';

    /** Moodle's own margin when it compares a query time with `logslow`. */
    private const float LOGSLOW_MARGIN = 0.00001;

    private SqlDialectInterface $dialect;

    /** @var array<string, mixed> */
    private array $dboptions;

    /**
     * @param string                    $component the plugin's component, whose
     *                                             prefix the default dialect
     *                                             gives every table
     * @param null|array<string, mixed> $dboptions the connection's database
     *                                             options; null reads them from
     *                                             `$db->export_dbconfig()`
     */
    public function __construct(
        private moodle_database $db,
        string $component,
        ?SqlDialectInterface $dialect = null,
        ?array $dboptions = null,
    ) {
        $this->dialect = $dialect ?? new MoodleSqlDialect($db, $component);
        $this->dboptions = $dboptions ?? $this->connectionDboptions();
    }

    /**
     * RowLock and Upsert hold on postgres, the mysql family and mssql. On mssql
     * they hold for the shapes the adapter can finish (MDL-028, item 44): a
     * locked read must be a single SELECT whose top-level FROM and JOIN sources
     * are all `{table}`s, and every one of them is locked; a locked read with a
     * derived table or a CTE as a top-level source, a table without braces,
     * APPLY, UNION, EXCEPT, INTERSECT or no FROM throws
     * `MiddagPersistenceException` instead of running with a partial lock.
     * Subqueries and CTEs outside the top-level FROM are not locked, as with
     * FOR UPDATE on postgres and mysql. An upsert is `INSERT ... VALUES ... ON
     * CONFLICT` as the dialect writes it, run as a MERGE.
     */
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
            // ON CONFLICT (postgres), ON DUPLICATE KEY UPDATE (mysql family) and a
            // MERGE (mssql): only for the families the dialect emits an idiom for.
            Capability::Upsert => $this->dialect instanceof MoodleSqlDialect
                ? $this->dialect->supportsUpsert()
                : true,
            // Moodle owns schema lifecycle via XMLDB/database_manager; no diffing here.
            Capability::SchemaDiff => false,
            // FOR UPDATE / FOR SHARE (InnoDB, pgsql) and table hints (mssql). On
            // mssql a locked read must be a single SELECT whose top-level
            // sources are all {table}s: a derived table or CTE as a source, a
            // table without braces, APPLY or UNION is refused, never half-locked.
            Capability::RowLock => true,
            // Unclaimed: UpdateLimit (UPDATE ... LIMIT exists only on the mysql
            // family; postgres and mssql have none, so the claim would not hold
            // on every engine), and any capability a later framework adds until
            // this adapter states it (supports() is total).
            default => false,
        };
    }

    public function dialect(): SqlDialectInterface
    {
        return $this->dialect;
    }

    public function execute(string $sql, array $params = []): int
    {
        return $this->statement(function () use ($sql, $params): int {
            if (preg_match(self::INSERT_COLUMNS, $sql, $insert) === 1) {
                $this->assertNoneIsLeftOut($insert[1], array_map(static fn (string $column): string => trim($column, " \t\r\n\"`[]"), explode(',', $insert[2])));
            }

            return $this->run($sql, $params === [] ? null : $params);
        });
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $sql = $this->forRead($sql);

        if ($sql === null) {
            return null;
        }

        $record = $this->statement(fn (): mixed => $this->settled($sql, $this->db->get_record_sql($sql, $params === [] ? null : $params)));

        return $record === false ? null : (array) $record;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        // get_records_sql() keys rows by the first selected column and overwrites
        // duplicates, so read through a recordset and keep every row.
        $sql = $this->forRead($sql);

        if ($sql === null) {
            return [];
        }

        $recordset = $this->statement(fn (): moodle_recordset => $this->settled($sql, $this->db->get_recordset_sql($sql, $params === [] ? null : $params)));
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
        $outermost = !$this->db->is_transaction_started();
        $queue = AfterCommit::track($this->db, $outermost);
        if ($outermost) {
            FirstFailure::forget($this->db);
        }

        $transaction = $this->db->start_delegated_transaction();
        $queue?->open();

        try {
            $mark = TransactionMark::place($this->db);
            // Also in a transaction that the host opened: what leaves asks here if it may.
            $result = AfterCommit::queue($this->db)->during($work, $this);
            $failure = $outermost ? FirstFailure::of($this->db) : null;

            if ($failure instanceof Throwable) {
                throw $mark->explain($failure);
            }

            $mark->assertStands();
            $transaction->allow_commit();
        } catch (Throwable $throwable) {
            $queue?->rollback();

            if (!$outermost) {
                FirstFailure::keep($this->db, $throwable);
            }

            try {
                $this->db->rollback_delegated_transaction($transaction, $throwable);
            } catch (Throwable) {
                // Moodle rethrows what it was given, or throws its own when the
                // server has ended the transaction. The first failure is below.
            }

            if ($outermost && $this->db->is_transaction_started()) {
                $this->db->force_transaction_rollback();
            }

            throw $throwable;
        }

        $queue?->commit();

        return $result;
    }

    public function insert(string $table, array $record): int
    {
        return $this->statement(function () use ($table, $record): int {
            $physical = $this->physical($table);
            $this->assertNoneIsLeftOut($physical, array_keys($record));

            return (int) $this->db->insert_record($physical, (object) $record);
        });
    }

    public function update(string $table, array $record): void
    {
        $this->statement(function () use ($table, $record): void {
            $this->db->update_record($this->physical($table), (object) $record);
        });
    }

    public function delete(string $table, array $conditions): void
    {
        if ($conditions === []) {
            // delete_records() with an empty array compiles to DELETE without WHERE
            // and wipes the table; refuse it, as the framework's own adapter does.
            throw new MiddagPersistenceException('SQL delete failed: refusing to delete all rows (empty conditions).');
        }

        $this->statement(function () use ($table, $conditions): void {
            $this->db->delete_records($this->physical($table), $conditions);
        });
    }

    public function find(string $table, array $conditions): ?array
    {
        $record = $this->translated(fn (): mixed => $this->db->get_record($this->physical($table), $conditions));

        return $record === false ? null : (array) $record;
    }

    public function findAll(string $table, array $conditions = []): array
    {
        $records = $this->translated(fn (): array => $this->db->get_records($this->physical($table), $conditions === [] ? null : $conditions));

        return array_values(array_map(static fn ($row): array => (array) $row, $records));
    }

    public function cursor(string $sql, array $params = []): iterable
    {
        $sql = $this->forRead($sql);

        if ($sql === null) {
            return;
        }

        $recordset = $this->statement(fn (): moodle_recordset => $this->settled($sql, $this->db->get_recordset_sql($sql, $params === [] ? null : $params)));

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
     * A read that also writes, such as `INSERT ... RETURNING`: on postgres
     * Moodle's driver takes it for a read, so its savepoint has to be moved.
     *
     * @template T
     *
     * @param T $result
     *
     * @return T
     */
    private function settled(string $sql, mixed $result): mixed
    {
        if ($this->firstKeyword($sql) !== 'SELECT' && $this->db->get_dbfamily() === 'postgres' && $this->db->is_transaction_started()) {
            $this->db->execute('SELECT 1');
        }

        return $result;
    }

    /**
     * Moodle creates a required column of short text with an empty default, on
     * every database, and refuses one that the table itself declares. So the
     * database would save nothing in the place of a value that was forgotten.
     *
     * @param list<int|string> $columns the ones that the statement writes
     *
     * @throws MiddagPersistenceException when a required one is not there
     */
    private function assertNoneIsLeftOut(string $table, array $columns): void
    {
        $written = array_map(strtolower(...), array_map(strval(...), $columns));

        foreach ($this->db->get_columns($table) as $name => $column) {
            if ($column->not_null && $column->has_default && $column->default_value === '' && !\in_array(strtolower((string) $name), $written, true)) {
                throw new MiddagPersistenceException(sprintf('The column "%s" is required, and the write has no value for it.', $name));
            }
        }
    }

    /**
     * One statement. When it fails, nothing that follows in the same
     * transaction is saved alone ({@see TransactionMark::holdWhatFollows()}).
     *
     * @template T
     *
     * @param callable(): T $statement
     *
     * @return T
     */
    private function statement(callable $statement): mixed
    {
        try {
            return $this->translated($statement);
        } catch (Throwable $throwable) {
            TransactionMark::holdWhatFollows($this->db);

            if ($this->db->is_transaction_started()) {
                FirstFailure::keep($this->db, $throwable);
            }

            throw $throwable;
        }
    }

    /**
     * What Moodle throws becomes our type, with no text of the database in the
     * message (DB-09): that text may hold data of a person. Moodle's exception
     * stays in `previous`, for the log.
     *
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    private function translated(callable $call): mixed
    {
        try {
            return $call();
        } catch (coding_exception|ddl_exception|dml_exception $exception) {
            if ($this->isRepeatedKey($exception)) {
                throw new MiddagDuplicateRecordException('A record with that key already exists.', 0, $exception);
            }

            throw new MiddagPersistenceException('The database refused the statement.', 0, $exception);
        }
    }

    /**
     * Moodle hands over the server's text and no error code, so a repeated key
     * is told by that text: MySQL and MariaDB, PostgreSQL, SQL Server. A
     * server that answers in another language gives the general error.
     */
    private function isRepeatedKey(Throwable $exception): bool
    {
        $text = $exception instanceof dml_exception ? (get_object_vars($exception)['error'] ?? null) : null;

        return is_string($text) && preg_match('/^Duplicate entry |duplicate key value violates unique constraint|Cannot insert duplicate key/', $text) === 1;
    }

    /**
     * @param null|array<int|string, mixed> $params
     */
    private function run(string $sql, ?array $params): int
    {
        if (preg_match(self::MSSQL_UPSERT, $sql, $upsert) === 1 && $this->db->get_dbfamily() === 'mssql') {
            $merge = $this->mergeBatch($upsert);

            return $this->inTransaction(fn (): int => $this->runMerge($merge, $params));
        }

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
        return preg_match('~\bRETURNING\b~i', $this->mask($sql)) === 1;
    }

    /**
     * The statement with every literal, comment, `[bracketed]` name and
     * parenthesised part blanked
     * to spaces of the same length, so offsets found in it hold in the original.
     */
    private function mask(string $sql): string
    {
        $blank = static fn (array $match): string => str_repeat(' ', \strlen($match[0]));
        $masked = preg_replace_callback(self::LITERALS, $blank, $sql) ?? $sql;
        // T-SQL [bracketed] names; elsewhere an array subscript, blanked alike.
        $masked = preg_replace_callback('~\[[^\]]*\]~', $blank, $masked) ?? $masked;

        do {
            $masked = preg_replace_callback('~\([^()]*\)~', $blank, $masked, -1, $replaced) ?? $masked;
        } while ($replaced > 0);

        return $masked;
    }

    /**
     * A SELECT finished for mssql, or null when it can return no row.
     *
     * The dialect's T-SQL clauses are appended where the contract puts them;
     * on mssql the lock hint moves after the first table of the top-level FROM,
     * a paginated query without a top-level ORDER BY gets `ORDER BY (SELECT
     * NULL)` (OFFSET requires one; the order stays unspecified, as without a
     * limit), and `FETCH NEXT 0 ROWS`, which SQL Server refuses, reads nothing.
     */
    private function forRead(string $sql): ?string
    {
        if ($this->db->get_dbfamily() !== 'mssql') {
            return $sql;
        }

        $hint = null;

        if (preg_match(self::MSSQL_LOCK, $sql, $lock, PREG_OFFSET_CAPTURE) === 1) {
            $hint = ' WITH (' . $lock[1][0] . ', ROWLOCK)';
            $sql = substr($sql, 0, $lock[0][1]) . substr($sql, $lock[0][1] + \strlen($lock[0][0]));
        }

        if (preg_match(self::MSSQL_PAGE, $sql, $page, PREG_OFFSET_CAPTURE) === 1) {
            if (($page[1][0] ?? null) === '0') {
                return null;
            }

            $head = substr($sql, 0, $page[0][1]);
            $top = $this->mask($head);

            if (preg_match('~(?<![.\w])ORDER\s+BY\b~i', $top) !== 1) {
                // SQL Server refuses ORDER BY (SELECT NULL) after DISTINCT and
                // on a UNION, EXCEPT or INTERSECT; the first column works there.
                $order = preg_match('~(?<![.\w])(?:DISTINCT|UNION|EXCEPT|INTERSECT)\b~i', $top) === 1 ? ' ORDER BY 1' : ' ORDER BY (SELECT NULL)';
                $sql = $head . $order . substr($sql, $page[0][1]);
            }
        }

        $this->refuseUnorderedInnerPages($sql);

        return $hint === null ? $sql : $this->placeHint($sql, $hint);
    }

    /**
     * Refuse a paginated subquery, derived table or UNION member without an
     * ORDER BY of its own: SQL Server rejects OFFSET without one, and only the
     * top-level page is completed here.
     */
    private function refuseUnorderedInnerPages(string $sql): void
    {
        $blank = static fn (array $match): string => str_repeat(' ', \strlen($match[0]));
        $flat = preg_replace_callback(self::LITERALS, $blank, $sql) ?? $sql;
        $flat = preg_replace_callback('~\[[^\]]*\]~', $blank, $flat) ?? $flat;

        $opens = [];

        foreach (str_split($flat) as $offset => $char) {
            if ($char === '(') {
                $opens[] = $offset;
            } elseif ($char === ')' && $opens !== []) {
                $open = array_pop($opens);
                $inner = substr($sql, $open + 1, $offset - $open - 1);

                if (preg_match(self::MSSQL_PAGE, $inner) === 1 && preg_match('~(?<![.\w])ORDER\s+BY\b~i', $this->mask($inner)) !== 1) {
                    throw new MiddagPersistenceException('SQL read failed: on mssql a paginated subquery or UNION member needs its own ORDER BY.');
                }
            }
        }
    }

    /**
     * Put a table hint after every table of the top-level FROM: the first one,
     * each JOIN and each comma-separated source, after its alias. FOR UPDATE
     * on postgres and mysql locks the matching rows of every table, so the
     * hint goes on each. A locked read is refused instead of running with a
     * partial lock when a source is not a `{table}` (a derived table, a CTE
     * name, a table without braces), when there is no top-level FROM, when
     * the statement combines SELECTs (UNION, EXCEPT, INTERSECT) or uses APPLY,
     * or when a source follows the point where the FROM list seemed to end.
     * Subqueries and CTEs outside the top-level FROM are not locked, as with
     * FOR UPDATE on postgres and mysql.
     */
    private function placeHint(string $sql, string $hint): string
    {
        $masked = $this->mask($sql);
        $refuse = static fn (string $why): MiddagPersistenceException => new MiddagPersistenceException('SQL read failed: on mssql a row lock needs ' . $why . '.');

        if (preg_match('~\b(?:UNION|EXCEPT|INTERSECT|APPLY)\b~i', $masked) === 1) {
            throw $refuse('a single SELECT over tables, not UNION, EXCEPT, INTERSECT or APPLY');
        }

        if (preg_match('~\bFROM\b~i', $masked, $from, PREG_OFFSET_CAPTURE) !== 1) {
            throw $refuse('a top-level FROM');
        }

        $start = $from[0][1];
        // A clause word ends the FROM list only as a keyword, never as a name
        // after a dot (b.offset) or inside a longer word.
        $end = preg_match('~(?<![.\w])(?:WHERE|GROUP\s+BY|HAVING|ORDER\s+BY|OFFSET)\b~i', $masked, $stop, PREG_OFFSET_CAPTURE, $start) === 1 ? $stop[0][1] : \strlen($masked);

        // Fail closed: no source may follow the end of the FROM list.
        if (preg_match('~(?<![.\w])(?:FROM|JOIN)\b|,\s*\{~i', substr($masked, $end)) === 1) {
            throw $refuse('a FROM list it can read to its end; a source follows a clause word');
        }
        $sources = substr($masked, $start, $end - $start);
        $pattern = '~(?:\bFROM|\bJOIN|,)\s*(?:(\{\w+\}(?:\s+(?:AS\s+)?(?!(?:' . self::NOT_AN_ALIAS . ')\b)[A-Za-z_]\w*)?)|(\S*))~i';
        preg_match_all($pattern, $sources, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $positions = [];

        foreach ($matches as $match) {
            if (($match[1][0] ?? '') === '') {
                throw $refuse('every source of the top-level FROM to be a {table}');
            }

            $position = $start + $match[1][1] + \strlen($match[1][0]);

            // What follows the table and its plain alias must not be a quoted
            // or bracketed alias, a dangling AS, or a hint already written.
            if (preg_match('~\G\s*(?:["\[(]|(?:AS|WITH)\b)~i', $sql, $next, 0, $position) === 1) {
                throw $refuse('each {table} with a plain alias or none, and no table hint of its own');
            }

            $positions[] = $position;
        }

        foreach (array_reverse($positions) as $position) {
            $sql = substr($sql, 0, $position) . $hint . substr($sql, $position);
        }

        return $sql;
    }

    /**
     * The T-SQL batch that runs the dialect's `INSERT ... ON CONFLICT` as a
     * MERGE and selects the number of rows it inserted or updated.
     *
     * NOCOUNT is on while the MERGE runs, so the count is the batch's first
     * result set. The MERGE runs in TRY/CATCH: on any error NOCOUNT is put back
     * as it was and the error is rethrown (THROW), so the session keeps its
     * setting and the caller gets an exception, never a count.
     *
     * With DO NOTHING and several rows, the source keeps the first row of each
     * key, in VALUES order, as postgres does: a later row with the same key is
     * skipped instead of hitting a duplicate key. A row with a NULL key is
     * always kept: NULLs never conflict, on postgres or in the MERGE.
     *
     * @param array<int, string> $upsert the MSSQL_UPSERT match
     */
    private function mergeBatch(array $upsert): string
    {
        [, $table, $columnList, $values, $keyList] = $upsert;
        $columns = array_map(trim(...), explode(',', $columnList));
        $keys = explode(', ', $keyList);
        $updates = preg_match_all('~(\w+) = excluded\.\w+~', $upsert[5] ?? '', $matches) > 0 ? $matches[1] : [];
        $source = static fn (string $column): string => 'middag_source.' . $column;
        $rows = $this->valueRows($values);

        if ($updates === [] && \count($rows) > 1) {
            $numbered = implode(', ', array_map(
                static fn (string $row, int $index): string => substr($row, 0, -1) . ', ' . ($index + 1) . ')',
                $rows,
                array_keys($rows),
            ));
            $using = \sprintf(
                '(SELECT %1$s FROM (SELECT *, ROW_NUMBER() OVER (PARTITION BY %2$s ORDER BY middag_row) AS middag_rank FROM (VALUES %3$s) AS middag_rows (%1$s, middag_row)) AS middag_ranked WHERE middag_rank = 1 OR %4$s)',
                implode(', ', $columns),
                implode(', ', $keys),
                $numbered,
                implode(' OR ', array_map(static fn (string $key): string => $key . ' IS NULL', $keys)),
            );
        } else {
            $using = \sprintf('(VALUES %s)', $values);
        }

        $merge = \sprintf(
            'MERGE INTO %s WITH (HOLDLOCK) AS middag_target USING %s AS middag_source (%s) ON %s',
            $table,
            $using,
            implode(', ', $columns),
            implode(' AND ', array_map(static fn (string $key): string => \sprintf('middag_target.%s = middag_source.%s', $key, $key), $keys)),
        );

        if ($updates !== []) {
            $merge .= ' WHEN MATCHED THEN UPDATE SET ' . implode(', ', array_map(static fn (string $column): string => \sprintf('%s = middag_source.%s', $column, $column), $updates));
        }

        $merge .= \sprintf(' WHEN NOT MATCHED THEN INSERT (%s) VALUES (%s);', implode(', ', $columns), implode(', ', array_map($source, $columns)));

        return 'DECLARE @middag_nocount INT = @@OPTIONS & 512; DECLARE @middag_count INT; SET NOCOUNT ON;'
            . ' BEGIN TRY ' . $merge . ' SET @middag_count = @@ROWCOUNT; END TRY'
            . ' BEGIN CATCH IF @middag_nocount = 0 SET NOCOUNT OFF; THROW; END CATCH;'
            . ' IF @middag_nocount = 0 SET NOCOUNT OFF; SELECT @middag_count AS n';
    }

    /**
     * Run a MERGE batch. The batch puts NOCOUNT back itself, in its CATCH, but
     * an error that aborts the batch before TRY runs (a missing table, found
     * only at execution by deferred name resolution) skips the CATCH; so when
     * the batch fails and NOCOUNT was off before it, this sets it off again,
     * best effort, and rethrows the original error.
     *
     * @param null|array<int|string, mixed> $params
     */
    private function runMerge(string $merge, ?array $params): int
    {
        $nocountWasOff = (int) $this->db->get_field_sql('SELECT @@OPTIONS & 512 AS n') === 0;

        try {
            return max(0, (int) $this->db->get_field_sql($merge, $params));
        } catch (Throwable $throwable) {
            if ($nocountWasOff) {
                try {
                    $this->db->execute('SET NOCOUNT OFF');
                } catch (Throwable) {
                    // Best effort: the original error is the one to report.
                }
            }

            throw $throwable;
        }
    }

    /**
     * The row tuples of a VALUES list, each with its parentheses, split at the
     * top level (parentheses and commas inside literals do not count).
     *
     * @return list<string>
     */
    private function valueRows(string $values): array
    {
        $blank = static fn (array $match): string => str_repeat(' ', \strlen($match[0]));
        $masked = preg_replace_callback(self::LITERALS, $blank, $values) ?? $values;
        $rows = [];
        $depth = 0;
        $open = 0;

        foreach (str_split($masked) as $offset => $char) {
            if ($char === '(') {
                if ($depth === 0) {
                    $open = $offset;
                }

                ++$depth;
            } elseif ($char === ')' && --$depth === 0) {
                $rows[] = substr($values, $open, $offset - $open + 1);
            }
        }

        return $rows;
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

        $joins = $this->db->is_transaction_started();

        return function () use ($statement, $params, $joins): int {
            $count = (int) $this->db->get_field_sql(
                "WITH middag_affected AS ({$statement}\n RETURNING 1) SELECT COUNT(*) FROM middag_affected",
                $params,
            );

            // Moodle's driver moves its savepoint after a write, and it took
            // this one for a read. Without the move, the next statement that
            // fails in the transaction undoes this write too.
            if ($joins) {
                $this->db->execute('SELECT 1');
            }

            return $count;
        };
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
     * The physical name of a logical table, without the `{...}` braces the
     * dialect writes: Moodle's record helpers add the site prefix themselves
     * and reject braces.
     */
    private function physical(string $table): string
    {
        return trim($this->dialect->table($table), '{}');
    }
}
