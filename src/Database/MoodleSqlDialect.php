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

use Middag\Framework\Database\Contract\SqlDialectInterface;
use Middag\Framework\Database\MysqlSqlDialect;
use Middag\Framework\Database\SqlIdentifier;
use Middag\Framework\Database\StandardSqlDialect;
use moodle_database;

use const SQL_PARAMS_NAMED;

/**
 * Moodle SQL dialect helpers for raw queries built by generic repositories.
 *
 * The Moodle-specific name/text/IN idioms live here:
 *  - `table()` wraps a logical name in braces (`middag_items` → `{middag_items}`)
 *    so Moodle's `$DB` prefixes it at execution time;
 *  - `compareText()` wraps in `sql_compare_text()` for TEXT/CLOB comparison;
 *  - `inClause()` delegates to `moodle_database::get_in_or_equal()` with named params.
 *
 * The LIMIT/OFFSET, upsert and row-lock idioms depend on the database family
 * (`$DB->get_dbfamily()`), so they are chosen per call:
 *  - `postgres`: `LIMIT ALL OFFSET n`, `ON CONFLICT (...) DO UPDATE SET col = excluded.col`
 *    and `FOR UPDATE` / `FOR SHARE`;
 *  - `mysql` (mysqli and mariadb): the framework {@see MysqlSqlDialect} idioms;
 *  - `mssql` (sqlsrv): `OFFSET n ROWS FETCH NEXT m ROWS ONLY`, the table hints
 *    `WITH (UPDLOCK, ROWLOCK)` / `WITH (HOLDLOCK, ROWLOCK)`, and the same
 *    `ON CONFLICT` text as postgres. None of the three is valid T-SQL where the
 *    contract appends it, so {@see MoodleConnectionAdapter} finishes the
 *    statement on mssql before it runs: it adds `ORDER BY (SELECT NULL)` when
 *    a paginated query has no top-level ORDER BY (OFFSET needs one), moves the
 *    lock hint to the first table after the top-level FROM, and runs an
 *    `INSERT ... ON CONFLICT` as a `MERGE`;
 *  - any other family is not handled: {@see self::supportsUpsert()} is false and
 *    the clauses fall back to the MySQL idioms, which the caller must not rely on.
 *
 * This is the only Moodle-specific SQL idiom layer; repositories that must emit
 * raw SQL depend on this contract, never on `$DB` directly.
 *
 * @internal
 */
final readonly class MoodleSqlDialect implements SqlDialectInterface
{
    private const string FAMILY_POSTGRES = 'postgres';

    private const string FAMILY_MYSQL = 'mysql';

    private const string FAMILY_MSSQL = 'mssql';

    private MysqlSqlDialect $mysql;

    private StandardSqlDialect $standard;

    public function __construct(private moodle_database $db)
    {
        $this->mysql = new MysqlSqlDialect();
        $this->standard = new StandardSqlDialect();
    }

    /**
     * Whether the database family has an upsert idiom this dialect emits.
     */
    public function supportsUpsert(): bool
    {
        return in_array($this->family(), [self::FAMILY_POSTGRES, self::FAMILY_MYSQL, self::FAMILY_MSSQL], true);
    }

    public function table(string $logicalName): string
    {
        return '{' . $logicalName . '}';
    }

    /**
     * Moodle DML owns identifier quoting: it prefixes `{table}` and its drivers
     * accept Moodle's lower-case names unquoted on every engine it ships, so
     * the segment is returned unchanged, as the contract allows a host whose
     * own API owns the quoting.
     */
    public function quoteIdentifier(string $segment): string
    {
        return $segment;
    }

    public function inClause(array $values, string $prefix = 'p'): array
    {
        if ($values === []) {
            // Degenerate IN () — emit a never-true predicate with no params.
            return ['IN (NULL)', []];
        }

        [$sql, $params] = $this->db->get_in_or_equal($values, SQL_PARAMS_NAMED, $prefix);

        return [$sql, $params];
    }

    public function compareText(string $column): string
    {
        return $this->db->sql_compare_text($column);
    }

    public function limitOffset(?int $limit, ?int $offset): string
    {
        if ($this->family() === self::FAMILY_MSSQL) {
            return $this->mssqlLimitOffset($limit, $offset);
        }

        if ($this->family() !== self::FAMILY_POSTGRES) {
            return $this->mysql->limitOffset($limit, $offset);
        }

        $hasLimit = $limit !== null && $limit >= 0;
        $hasOffset = $offset !== null && $offset > 0;

        if (!$hasLimit && !$hasOffset) {
            return '';
        }

        if (!$hasLimit) {
            return ' LIMIT ALL OFFSET ' . $offset;
        }

        return $hasOffset ? ' LIMIT ' . $limit . ' OFFSET ' . $offset : ' LIMIT ' . $limit;
    }

    public function lockClause(string $mode): string
    {
        // The MySQL family spells a shared lock `LOCK IN SHARE MODE` (valid on
        // MariaDB too); PostgreSQL uses the standard `FOR SHARE`.
        if ($this->family() === self::FAMILY_POSTGRES) {
            return $this->standard->lockClause($mode);
        }

        if ($this->family() === self::FAMILY_MSSQL) {
            // A table hint; the adapter moves it after the locked table.
            return $mode === 'share' ? ' WITH (HOLDLOCK, ROWLOCK)' : ' WITH (UPDLOCK, ROWLOCK)';
        }

        return $this->mysql->lockClause($mode);
    }

    public function upsertClause(array $uniqueBy, array $update): string
    {
        if ($this->family() === self::FAMILY_MSSQL) {
            // The adapter runs `INSERT ... ON CONFLICT` as a MERGE on mssql;
            // Moodle owns the quoting, so the names stay bare.
            $uniqueBy = array_map(SqlIdentifier::name(...), $uniqueBy);
            $update = array_map(SqlIdentifier::name(...), $update);
            $conflict = implode(', ', $uniqueBy);

            if ($update === []) {
                return \sprintf(' ON CONFLICT (%s) DO NOTHING', $conflict);
            }

            return \sprintf(' ON CONFLICT (%s) DO UPDATE SET %s', $conflict, implode(', ', array_map(
                static fn (string $column): string => \sprintf('%s = excluded.%s', $column, $column),
                $update,
            )));
        }

        if ($this->family() === self::FAMILY_POSTGRES) {
            return $this->standard->upsertClause($uniqueBy, $update);
        }

        return $this->mysql->upsertClause($uniqueBy, $update);
    }

    /**
     * T-SQL pagination. A limit with no offset starts at row 0; the adapter
     * adds the ORDER BY that OFFSET requires when the query has none.
     */
    private function mssqlLimitOffset(?int $limit, ?int $offset): string
    {
        $hasLimit = $limit !== null && $limit >= 0;
        $hasOffset = $offset !== null && $offset > 0;

        if (!$hasLimit && !$hasOffset) {
            return '';
        }

        $sql = ' OFFSET ' . ($hasOffset ? $offset : 0) . ' ROWS';

        return $hasLimit ? $sql . ' FETCH NEXT ' . $limit . ' ROWS ONLY' : $sql;
    }

    private function family(): string
    {
        return (string) $this->db->get_dbfamily();
    }
}
