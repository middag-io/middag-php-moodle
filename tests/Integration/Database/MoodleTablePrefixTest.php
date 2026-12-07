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

use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\MoodleSqlDialect;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use xmldb_table;

/**
 * A logical table name reaches the plugin's physical table on the site's
 * engine: the table is created by xmldb under the name Moodle requires of a
 * plugin table (`local_fixtureone_` + logical name), and the query builder,
 * the record helpers and raw SQL through the dialect all read and write it.
 *
 * @internal
 */
#[CoversClass(MoodleSqlDialect::class)]
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleTablePrefixTest extends TestCase
{
    private const string COMPONENT = 'local_fixtureone';

    private const string LOGICAL = 'middag_prefix';

    private const string PHYSICAL = 'local_fixtureone_middag_prefix';

    private moodle_database $db;

    private MoodleConnectionAdapter $adapter;

    protected function setUp(): void
    {
        global $DB;

        $this->db = $DB;
        $this->adapter = new MoodleConnectionAdapter($DB, self::COMPONENT);
        $this->tearDown();

        $table = new xmldb_table(self::PHYSICAL);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, '');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $this->db->get_manager()->create_table($table);
    }

    protected function tearDown(): void
    {
        $dbman = $this->db->get_manager();
        $table = new xmldb_table(self::PHYSICAL);

        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
    }

    #[Test]
    public function theDialectNamesThePhysicalTable(): void
    {
        $this->assertSame('{' . self::PHYSICAL . '}', $this->adapter->dialect()->table(self::LOGICAL));
    }

    #[Test]
    public function aBuilderWriteLandsInThePhysicalTable(): void
    {
        $id = QueryBuilder::on($this->adapter, self::LOGICAL)->insertGetId(['name' => 'built']);

        $this->assertSame('built', $this->db->get_field(self::PHYSICAL, 'name', ['id' => $id]));
        $this->assertSame(['name' => 'built'], QueryBuilder::on($this->adapter, self::LOGICAL)->select('name')->where('id', $id)->first());
    }

    #[Test]
    public function theRecordHelpersReadAndWriteThePhysicalTable(): void
    {
        $id = $this->adapter->insert(self::LOGICAL, ['name' => 'first']);
        $this->adapter->update(self::LOGICAL, ['id' => $id, 'name' => 'second']);

        $this->assertSame('second', $this->db->get_field(self::PHYSICAL, 'name', ['id' => $id]));
        $this->assertSame('second', $this->adapter->find(self::LOGICAL, ['id' => $id])['name'] ?? null);
        $this->assertCount(1, $this->adapter->findAll(self::LOGICAL));

        $this->adapter->delete(self::LOGICAL, ['id' => $id]);

        $this->assertSame(0, $this->db->count_records(self::PHYSICAL));
    }

    #[Test]
    public function rawSqlThroughTheDialectReadsThePhysicalTable(): void
    {
        $this->db->insert_record(self::PHYSICAL, (object) ['name' => 'raw']);

        $row = $this->adapter->fetch('SELECT name FROM ' . $this->adapter->dialect()->table(self::LOGICAL) . ' WHERE name = :name', ['name' => 'raw']);

        $this->assertSame(['name' => 'raw'], $row);
    }
}
