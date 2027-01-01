<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Middag\Moodle\Database\Schema\XmldbSchemaAdapter;

/**
 * The tables of a case in the database of the site, made by the builder of the
 * library and taken away in the end.
 *
 * In Moodle the id of a row is a number that the database gives. So the name
 * that a case gives to a row is another column, `ref`, which does not repeat.
 */
final class Tables
{
    private readonly XmldbSchemaAdapter $builder;

    public function __construct()
    {
        global $DB;

        $this->builder = new XmldbSchemaAdapter($DB->get_manager(), $DB);
        $this->remove();
    }

    public function builder(): XmldbSchemaAdapter
    {
        return $this->builder;
    }

    /** @param list<array<string, mixed>>|list<string> $columns */
    public function create(string $name, array $columns, bool $withRef = true): void
    {
        $this->builder->createTable(self::described($name, $columns, $withRef));
    }

    /**
     * @param list<array<string, mixed>>|list<string> $columns
     *
     * @return array<string, mixed>
     */
    public static function described(string $name, array $columns, bool $withRef = true): array
    {
        return [
            'name' => CaseKernel::COMPONENT . '_' . $name,
            'columns' => [
                ['name' => 'id', 'type' => 'int', 'length' => 10, 'notnull' => true, 'sequence' => true],
                ...($withRef ? [['name' => 'ref', 'type' => 'varchar', 'length' => 64, 'notnull' => true]] : []),
                ...array_map(static fn (array|string $column): array => is_array($column) ? $column : ['name' => $column, 'type' => 'varchar', 'length' => 255], $columns),
            ],
            'keys' => [['name' => 'primary', 'type' => 'primary', 'fields' => ['id']]],
            'indexes' => $withRef ? [['name' => 'ref', 'unique' => true, 'fields' => ['ref']]] : [],
        ];
    }

    /** Every table of the plugin that is not the one of the failures. */
    public function remove(): void
    {
        global $DB;

        if ($DB->is_transaction_started()) {
            $DB->force_transaction_rollback();
        }

        foreach ($DB->get_tables(false) as $table) {
            if (str_starts_with($table, CaseKernel::COMPONENT . '_') && $table !== CaseKernel::COMPONENT . '_failed') {
                $this->builder->dropTable($table);
            }
        }
    }
}
