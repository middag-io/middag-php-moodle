<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database\Schema;

use database_manager;
use Middag\Framework\Database\Contract\SchemaBuilderAdapterInterface;
use Middag\Framework\Exception\MiddagPersistenceException;
use moodle_database;
use Throwable;
use xmldb_field;
use xmldb_index;
use xmldb_table;

/**
 * Moodle xmldb implementation of SchemaBuilderAdapterInterface.
 *
 * Translates platform-agnostic descriptor arrays into Moodle xmldb DDL operations
 * executed via the database_manager.
 *
 * Descriptor type strings → XMLDB_TYPE_* constants:
 *   int, integer, bigint, smallint, boolean, bool → INTEGER
 *   char, varchar, date, datetime → CHAR
 *   text, longtext → TEXT; float → FLOAT; binary, blob → BINARY
 *   number, decimal, numeric → NUMBER (decimal and numeric with their places)
 *
 * Public surface: install/migration flows above this lib instantiate it with the
 * host {@see database_manager}; a `SchemaBuilderAdapterInterface` cannot be
 * obtained without naming the concrete.
 *
 * @api
 */
final readonly class XmldbSchemaAdapter implements SchemaBuilderAdapterInterface
{
    /**
     * @param null|moodle_database $db connection used for index introspection;
     *                                 defaults to the host global $DB
     */
    public function __construct(
        private database_manager $dbman,
        private ?moodle_database $db = null,
    ) {}

    public function createTable(array $descriptor): void
    {
        try {
            $table = new xmldb_table($descriptor['name']);

            if (!empty($descriptor['comment'])) {
                $table->setComment($descriptor['comment']);
            }

            foreach ($descriptor['columns'] ?? [] as $column) {
                $table->add_field(
                    $column['name'],
                    $this->mapType($column['type']),
                    $this->precision($column),
                    null,
                    $this->isNotNull($column) ? XMLDB_NOTNULL : null,
                    ($column['sequence'] ?? false) ? XMLDB_SEQUENCE : null,
                    $column['default'] ?? null,
                );
            }

            foreach ($this->keys($descriptor) as $key) {
                $table->add_key(
                    $key['name'],
                    $this->mapKeyType($key['type']),
                    $key['fields'],
                    $key['reftable'] ?? null,
                    $key['reffields'] ?? null,
                );
            }

            foreach ($descriptor['indexes'] ?? [] as $index) {
                $table->add_index(
                    $index['name'],
                    $index['unique'] ?? false ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE,
                    $index['fields'],
                );
            }

            $this->dbman->create_table($table);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to create table ' . $descriptor['name'] . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }
    }

    public function dropTable(string $tableName): void
    {
        try {
            $table = new xmldb_table($tableName);
            $this->dbman->drop_table($table);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException('Failed to drop table ' . $tableName . ': ' . $throwable->getMessage(), 0, $throwable);
        }
    }

    public function addColumn(string $tableName, array $column): void
    {
        try {
            $table = new xmldb_table($tableName);
            $field = new xmldb_field(
                $column['name'],
                $this->mapType($column['type']),
                $this->precision($column),
                null,
                $this->isNotNull($column) ? XMLDB_NOTNULL : null,
                ($column['sequence'] ?? false) ? XMLDB_SEQUENCE : null,
                $column['default'] ?? null,
            );
            $this->dbman->add_field($table, $field);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to add column ' . $column['name'] . ' to ' . $tableName . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }
    }

    public function dropColumn(string $tableName, string $columnName): void
    {
        try {
            $table = new xmldb_table($tableName);
            $field = new xmldb_field($columnName);

            // An index still pointing at the column makes the drop impossible:
            // Moodle answers "column X cannot be modified. Dependency found
            // with index Y" and the migration dies mid-upgrade. The caller
            // asked for the column to go, and an index over a column that no
            // longer exists has nothing to describe, so the indexes covering it
            // go first.
            //
            // Moodle implements <KEY TYPE="foreign"> and <KEY TYPE="unique"> as
            // plain indexes, so this also covers a column declared as a key by
            // the origin's install.xml — which is how a 5.0.0 site reached the
            // migration that drops that column and stopped it.
            foreach ($this->indexesCovering($tableName, $columnName) as $name => $definition) {
                $index = new xmldb_index(
                    (string) $name,
                    ($definition['unique'] ?? false) ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE,
                    $definition['columns'] ?? [],
                );

                if ($this->dbman->index_exists($table, $index)) {
                    $this->dbman->drop_index($table, $index);
                }
            }

            $this->dbman->drop_field($table, $field);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to drop column ' . $columnName . ' from ' . $tableName . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }
    }

    public function addIndex(string $tableName, array $index): void
    {
        try {
            $table = new xmldb_table($tableName);
            $idx = new xmldb_index(
                $index['name'],
                $index['unique'] ?? false ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE,
                $index['fields'],
            );
            $this->dbman->add_index($table, $idx);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to add index ' . $index['name'] . ' on ' . $tableName . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }
    }

    /**
     * Moodle gives its own name to each index and finds it by the columns. So the
     * columns, in their order, say which index leaves, and `$indexName` is ignored:
     * a wrong name cannot be noticed here. An index that does not exist is not an
     * error, and a failure of the database is one.
     *
     * @param list<string> $fields
     *
     * @throws MiddagPersistenceException when no column is given, when another index covers the same columns in another order, or when the database fails
     */
    public function dropIndex(string $tableName, string $indexName, array $fields): void
    {
        if ($fields === []) {
            throw new MiddagPersistenceException(sprintf('Moodle finds an index by its columns: pass the ones of "%s" on "%s" in $fields.', $indexName, $tableName));
        }

        if (!$this->indexExistsOnColumns($tableName, $fields)) {
            return;
        }

        // Moodle does not look at the order of the columns, and drops the first that it finds.
        $alike = array_filter(
            $this->indexesOf($tableName),
            static fn (array $columns): bool => count($columns) === count($fields) && array_diff($columns, $fields) === [],
        );

        if (count(array_unique($alike, SORT_REGULAR)) > 1) {
            throw new MiddagPersistenceException(sprintf(
                'The table "%s" has indexes over the same columns in another order: %s. Moodle cannot tell them apart, so nothing was dropped. Drop the one over (%s) by its name, with the SQL of the database, and run this again.',
                $tableName,
                implode(' and ', array_map(static fn (string $name, array $columns): string => sprintf('"%s" (%s)', $name, implode(', ', $columns)), array_keys($alike), $alike)),
                implode(', ', $fields),
            ));
        }

        try {
            $table = new xmldb_table($tableName);
            $idx = new xmldb_index($indexName, XMLDB_INDEX_NOTUNIQUE, $fields);
            $this->dbman->drop_index($table, $idx);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to drop index ' . $indexName . ' from ' . $tableName . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }
    }

    public function tableExists(string $tableName): bool
    {
        return $this->dbman->table_exists(new xmldb_table($tableName));
    }

    public function columnExists(string $tableName, string $columnName): bool
    {
        return $this->dbman->field_exists(new xmldb_table($tableName), new xmldb_field($columnName));
    }

    /**
     * Compare the ordered column list of every live index of the table.
     *
     * database_manager::find_index_name() is not used: it matches the column
     * set regardless of order, while this contract requires the exact order.
     *
     * @param list<string> $columns
     */
    public function indexExistsOnColumns(string $tableName, array $columns): bool
    {
        return $columns !== [] && $this->tableExists($tableName) && in_array($columns, $this->indexesOf($tableName), true);
    }

    /**
     * Live indexes of `$table_name` that include `$column_name`.
     *
     * Without a usable connection the answer is "none": the drop is attempted
     * and whatever the database says comes back as a MiddagPersistenceException.
     *
     * @return array<string, array{unique?: bool, columns?: list<string>}>
     */
    private function indexesCovering(string $table_name, string $column_name): array
    {
        try {
            $indexes = $this->connection()->get_indexes($table_name);
        } catch (Throwable) {
            return [];
        }

        return array_filter(
            $indexes,
            static fn (array $definition): bool => in_array($column_name, $definition['columns'] ?? [], true),
        );
    }

    private function connection(): moodle_database
    {
        if ($this->db instanceof moodle_database) {
            return $this->db;
        }

        global $DB;

        return $DB;
    }

    /**
     * Map a descriptor type string to an XMLDB_TYPE_* constant.
     *
     * @throws MiddagPersistenceException when the type is unknown
     */
    private function mapType(string $type): int
    {
        return match (strtolower($type)) {
            'int', 'integer', 'bigint', 'smallint', 'boolean', 'bool' => XMLDB_TYPE_INTEGER,
            // Moodle has no type for a date: the text that the other hosts
            // store is kept as it is.
            'char', 'varchar', 'date', 'datetime' => XMLDB_TYPE_CHAR,
            'text', 'longtext' => XMLDB_TYPE_TEXT,
            'float' => XMLDB_TYPE_FLOAT,
            'number', 'decimal', 'numeric' => XMLDB_TYPE_NUMBER,
            'binary', 'blob' => XMLDB_TYPE_BINARY,
            default => throw new MiddagPersistenceException('Unknown column type: ' . $type),
        };
    }

    /**
     * The ordered columns of every live index of the table, by the name in the database.
     *
     * @return array<string, list<string>>
     */
    private function indexesOf(string $tableName): array
    {
        try {
            $indexes = $this->connection()->get_indexes($tableName);
        } catch (Throwable $throwable) {
            throw new MiddagPersistenceException(
                'Failed to read indexes of ' . $tableName . ': ' . $throwable->getMessage(),
                0,
                $throwable,
            );
        }

        return array_map(static fn (array $index): array => array_values($index['columns'] ?? []), $indexes);
    }

    /**
     * A sequence never holds a null, and SQL Server refuses one that may.
     *
     * @param array<string, mixed> $column
     */
    private function isNotNull(array $column): bool
    {
        return ($column['notnull'] ?? false) || ($column['sequence'] ?? false);
    }

    /**
     * The keys of the table. As on the other databases, a sequence is the primary
     * key when the descriptor names none: Moodle refuses a sequence with no key.
     *
     * @param array<string, mixed> $descriptor
     *
     * @return list<array<string, mixed>>
     */
    private function keys(array $descriptor): array
    {
        $keys = array_values($descriptor['keys'] ?? []);

        if (in_array('primary', array_column($keys, 'type'), true)) {
            return $keys;
        }

        foreach ($descriptor['columns'] ?? [] as $column) {
            if ($column['sequence'] ?? false) {
                return [['name' => 'primary', 'type' => 'primary', 'fields' => [$column['name']]], ...$keys];
            }
        }

        return $keys;
    }

    /**
     * The XMLDB precision of a column: what the descriptor says, or what a type
     * that carries none needs.
     *
     * @param array<string, mixed> $column
     */
    private function precision(array $column): ?string
    {
        $type = strtolower((string) $column['type']);
        $length = $column['length'] ?? null;

        $precision = match ($type) {
            // As the other hosts make it: the length, then the decimal places.
            'decimal', 'numeric' => ($length ?? 10) . ',' . ($column['decimals'] ?? 2),
            'boolean', 'bool' => $length ?? 1,
            'smallint' => $length ?? 4,
            'int', 'integer' => $length ?? 10,
            'bigint' => $length ?? 18,
            'varchar' => $length ?? 255,
            'date' => $length ?? 10,
            'datetime' => $length ?? 19,
            default => $length,
        };

        return $precision === null ? null : (string) $precision;
    }

    /**
     * Map a descriptor key type string to an XMLDB_KEY_* constant.
     *
     * @throws MiddagPersistenceException when the type is unknown
     */
    private function mapKeyType(string $type): int
    {
        return match ($type) {
            'primary' => XMLDB_KEY_PRIMARY,
            'unique' => XMLDB_KEY_UNIQUE,
            'foreign' => XMLDB_KEY_FOREIGN,
            default => throw new MiddagPersistenceException('Unknown key type: ' . $type),
        };
    }
}
