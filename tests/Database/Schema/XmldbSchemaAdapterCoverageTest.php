<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Database\Schema;

use database_manager;
use Middag\Framework\Database\Contract\SchemaBuilderAdapterInterface;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\Schema\XmldbSchemaAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use xmldb_index;

/**
 * Test XmldbSchemaAdapter.
 *
 * Translates descriptor arrays into Moodle xmldb DDL via a database_manager
 * (mocked). xmldb_table/field/index are runtime stand-ins from
 * tests/bootstrap.php; DDL failures are wrapped in MiddagPersistenceException.
 *
 * @internal
 */
#[CoversClass(XmldbSchemaAdapter::class)]
final class XmldbSchemaAdapterCoverageTest extends TestCase
{
    private database_manager&MockObject $dbman;

    private XmldbSchemaAdapter $adapter;

    protected function setUp(): void
    {
        $this->dbman = $this->createMock(database_manager::class);
        $this->adapter = new XmldbSchemaAdapter($this->dbman);
    }

    #[Test]
    public function createTableBuildsFullDescriptorAndDelegates(): void
    {
        $this->dbman->expects($this->once())->method('create_table');

        $this->adapter->createTable([
            'name' => 'mdl_items',
            'comment' => 'MIDDAG items',
            'columns' => [
                ['name' => 'id', 'type' => 'int', 'notnull' => true, 'sequence' => true],
                ['name' => 'title', 'type' => 'char', 'length' => 255],
                ['name' => 'body', 'type' => 'text'],
                ['name' => 'weight', 'type' => 'float'],
                ['name' => 'amount', 'type' => 'number'],
                ['name' => 'blob', 'type' => 'binary'],
            ],
            'keys' => [
                ['name' => 'primary', 'type' => 'primary', 'fields' => ['id']],
                ['name' => 'uq', 'type' => 'unique', 'fields' => ['title']],
                ['name' => 'fk', 'type' => 'foreign', 'fields' => ['ref'], 'reftable' => 'other', 'reffields' => ['id']],
            ],
            'indexes' => [
                ['name' => 'ix_u', 'type' => 'x', 'unique' => true, 'fields' => ['title']],
                ['name' => 'ix_n', 'type' => 'x', 'fields' => ['body']],
            ],
        ]);
    }

    #[Test]
    public function createTableWorksWithMinimalDescriptor(): void
    {
        $this->dbman->expects($this->once())->method('create_table');

        $this->adapter->createTable(['name' => 'mdl_bare']);
    }

    #[Test]
    public function createTableWrapsFailuresInPersistenceException(): void
    {
        $this->dbman->method('create_table')->willThrowException(new RuntimeException('ddl'));

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('mdl_items');

        $this->adapter->createTable(['name' => 'mdl_items']);
    }

    #[Test]
    public function createTableRejectsUnknownColumnType(): void
    {
        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->createTable([
            'name' => 'mdl_items',
            'columns' => [['name' => 'x', 'type' => 'geometry']],
        ]);
    }

    #[Test]
    public function createTableRejectsUnknownKeyType(): void
    {
        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->createTable([
            'name' => 'mdl_items',
            'keys' => [['name' => 'k', 'type' => 'spatial', 'fields' => ['x']]],
        ]);
    }

    #[Test]
    public function dropTableDelegates(): void
    {
        $this->dbman->expects($this->once())->method('drop_table');

        $this->adapter->dropTable('mdl_items');
    }

    #[Test]
    public function dropTableWrapsFailures(): void
    {
        $this->dbman->method('drop_table')->willThrowException(new RuntimeException('x'));

        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->dropTable('mdl_items');
    }

    #[Test]
    public function addColumnDelegates(): void
    {
        $this->dbman->expects($this->once())->method('add_field');

        $this->adapter->addColumn('mdl_items', ['name' => 'new', 'type' => 'int']);
    }

    #[Test]
    public function addColumnWrapsFailures(): void
    {
        $this->dbman->method('add_field')->willThrowException(new RuntimeException('x'));

        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->addColumn('mdl_items', ['name' => 'new', 'type' => 'int']);
    }

    #[Test]
    public function dropColumnDelegates(): void
    {
        $this->dbman->expects($this->once())->method('drop_field');

        $this->adapter->dropColumn('mdl_items', 'old');
    }

    #[Test]
    public function dropColumnWrapsFailures(): void
    {
        $this->dbman->method('drop_field')->willThrowException(new RuntimeException('x'));

        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->dropColumn('mdl_items', 'old');
    }

    #[Test]
    public function dropColumnDropsTheIndexesCoveringItFirst(): void
    {
        // Moodle refuses to drop a column an index still points at; a <KEY
        // TYPE="foreign"> is one of those indexes.
        $db = $this->createMock(moodle_database::class);
        $db->method('get_indexes')->willReturn([
            'mdl_midditem_con_ix' => ['unique' => false, 'columns' => ['contextid']],
            'mdl_midditem_gui_uix' => ['unique' => true, 'columns' => ['guid']],
        ]);

        $adapter = new XmldbSchemaAdapter($this->dbman, $db);

        $this->dbman->method('index_exists')->willReturn(true);
        $this->dbman->expects($this->once())->method('drop_index');
        $this->dbman->expects($this->once())->method('drop_field');

        $adapter->dropColumn('mdl_middag_items', 'contextid');
    }

    #[Test]
    public function dropColumnLeavesIndexesOverOtherColumnsAlone(): void
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_indexes')->willReturn([
            'mdl_midditem_gui_uix' => ['unique' => true, 'columns' => ['guid']],
        ]);

        $adapter = new XmldbSchemaAdapter($this->dbman, $db);

        $this->dbman->expects($this->never())->method('drop_index');
        $this->dbman->expects($this->once())->method('drop_field');

        $adapter->dropColumn('mdl_middag_items', 'contextid');
    }

    #[Test]
    public function addIndexDelegates(): void
    {
        $this->dbman->expects($this->once())->method('add_index');

        $this->adapter->addIndex('mdl_items', ['name' => 'ix', 'unique' => true, 'fields' => ['a']]);
    }

    #[Test]
    public function addIndexPassesTheMoodleBooleanIndexType(): void
    {
        // XMLDB_INDEX_UNIQUE / XMLDB_INDEX_NOTUNIQUE are true / false in Moodle,
        // whatever its PHPDoc says; xmldb_index reads the type as !empty($type).
        $captured = [];
        $this->dbman->expects($this->exactly(2))->method('add_index')
            ->willReturnCallback(function ($table, $index) use (&$captured): void {
                $captured[] = $index;
            });

        $this->adapter->addIndex('mdl_items', ['name' => 'uix', 'unique' => true, 'fields' => ['a']]);
        $this->adapter->addIndex('mdl_items', ['name' => 'ix', 'fields' => ['b']]);

        self::assertSame([true, ['a']], $captured[0]->ctor_args);
        self::assertSame([false, ['b']], $captured[1]->ctor_args);
    }

    #[Test]
    public function addIndexWrapsFailures(): void
    {
        $this->dbman->method('add_index')->willThrowException(new RuntimeException('x'));

        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->addIndex('mdl_items', ['name' => 'ix', 'fields' => ['a']]);
    }

    #[Test]
    public function dropIndexDelegates(): void
    {
        $this->dbman->expects($this->once())->method('drop_index');

        $this->adapter->dropIndex('mdl_items', 'ix');
    }

    #[Test]
    public function dropIndexPassesFieldsToXmldbIndexSoMoodleCanLocateIt(): void
    {
        // Regression: Moodle resolves the physical index by field-set
        // (find_index_name), not by the xmldb_index name. A name-only index
        // silently fails to drop and a dependent column drop then blows up on
        // Postgres. The adapter must forward $fields onto the xmldb_index.
        $captured = null;
        $this->dbman->expects($this->once())->method('drop_index')
            ->willReturnCallback(function ($table, $index) use (&$captured): void {
                $captured = $index;
            });

        $this->adapter->dropIndex('mdl_middag_audit_log', 'userid', ['userid']);

        self::assertInstanceOf(xmldb_index::class, $captured);
        self::assertSame([XMLDB_INDEX_NOTUNIQUE, ['userid']], $captured->ctor_args);
    }

    #[Test]
    public function dropIndexFallsBackToNameAsFieldWhenNoFieldsGiven(): void
    {
        $captured = null;
        $this->dbman->expects($this->once())->method('drop_index')
            ->willReturnCallback(function ($table, $index) use (&$captured): void {
                $captured = $index;
            });

        $this->adapter->dropIndex('mdl_items', 'ix');

        self::assertInstanceOf(xmldb_index::class, $captured);
        self::assertSame([XMLDB_INDEX_NOTUNIQUE, ['ix']], $captured->ctor_args);
    }

    #[Test]
    public function dropIndexWrapsFailures(): void
    {
        $this->dbman->method('drop_index')->willThrowException(new RuntimeException('x'));

        $this->expectException(MiddagPersistenceException::class);

        $this->adapter->dropIndex('mdl_items', 'ix');
    }

    #[Test]
    public function tableExistsDelegatesToDbman(): void
    {
        $this->dbman->method('table_exists')->willReturn(true);

        $this->assertTrue($this->adapter->tableExists('mdl_items'));
    }

    #[Test]
    public function columnExistsDelegatesToDbman(): void
    {
        $this->dbman->method('field_exists')->willReturn(false);

        $this->assertFalse($this->adapter->columnExists('mdl_items', 'ghost'));
    }

    #[Test]
    public function indexExistsOnColumnsMatchesTheExactOrderedColumnList(): void
    {
        $this->dbman->method('table_exists')->willReturn(true);
        $db = $this->createMock(moodle_database::class);
        $db->method('get_indexes')->with('job')->willReturn([
            'mdl_job_sta_ix' => ['unique' => false, 'columns' => ['status', 'claimed']],
            'mdl_job_lan_uix' => ['unique' => true, 'columns' => ['lane']],
        ]);
        $adapter = new XmldbSchemaAdapter($this->dbman, $db);

        $this->assertTrue($adapter->indexExistsOnColumns('job', ['status', 'claimed']));
        $this->assertTrue($adapter->indexExistsOnColumns('job', ['lane']));
        $this->assertFalse($adapter->indexExistsOnColumns('job', ['claimed', 'status']));
        $this->assertFalse($adapter->indexExistsOnColumns('job', ['status']));
    }

    #[Test]
    public function indexExistsOnColumnsIsFalseForAnAbsentTableOrNoColumns(): void
    {
        $this->dbman->method('table_exists')->willReturn(false);
        $db = $this->createMock(moodle_database::class);
        $db->expects($this->never())->method('get_indexes');
        $adapter = new XmldbSchemaAdapter($this->dbman, $db);

        $this->assertFalse($adapter->indexExistsOnColumns('absent', ['a']));
        $this->assertFalse($adapter->indexExistsOnColumns('absent', []));
    }

    #[Test]
    public function indexExistsOnColumnsWrapsFailures(): void
    {
        $this->dbman->method('table_exists')->willReturn(true);
        $db = $this->createMock(moodle_database::class);
        $db->method('get_indexes')->willThrowException(new RuntimeException('x'));
        $adapter = new XmldbSchemaAdapter($this->dbman, $db);

        $this->expectException(MiddagPersistenceException::class);
        $adapter->indexExistsOnColumns('job', ['status']);
    }

    #[Test]
    public function implementsSchemaBuilderAdapterInterface(): void
    {
        $this->assertInstanceOf(SchemaBuilderAdapterInterface::class, $this->adapter);
    }

    #[Test]
    #[DataProvider('typesOfTheOtherHosts')]
    public function aTypeOfTheOtherHostsIsAccepted(string $type, int $xmldbType, ?string $precision): void
    {
        $field = null;
        $dbman = $this->createMock(database_manager::class);
        $dbman->expects($this->once())->method('create_table')->willReturnCallback(static function (object $table) use (&$field): void {
            $field = $table->fields['c'];
        });

        (new XmldbSchemaAdapter($dbman))->createTable(['name' => 'local_x', 'columns' => [['name' => 'c', 'type' => $type]]]);

        self::assertSame([$xmldbType, $precision], $field);
    }

    /**
     * @return iterable<string, array{string, int, null|string}>
     */
    public static function typesOfTheOtherHosts(): iterable
    {
        yield 'integer' => ['integer', XMLDB_TYPE_INTEGER, '10'];

        yield 'bigint' => ['bigint', XMLDB_TYPE_INTEGER, '18'];

        yield 'smallint' => ['smallint', XMLDB_TYPE_INTEGER, '4'];

        yield 'boolean' => ['boolean', XMLDB_TYPE_INTEGER, '1'];

        yield 'bool' => ['bool', XMLDB_TYPE_INTEGER, '1'];

        yield 'varchar' => ['varchar', XMLDB_TYPE_CHAR, '255'];

        yield 'date' => ['date', XMLDB_TYPE_CHAR, '10'];

        yield 'datetime' => ['datetime', XMLDB_TYPE_CHAR, '19'];

        yield 'longtext' => ['longtext', XMLDB_TYPE_TEXT, null];

        yield 'decimal' => ['decimal', XMLDB_TYPE_NUMBER, '10,2'];

        yield 'numeric' => ['numeric', XMLDB_TYPE_NUMBER, '10,2'];

        yield 'blob' => ['blob', XMLDB_TYPE_BINARY, null];
    }
}
