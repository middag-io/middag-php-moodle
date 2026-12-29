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

use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The columns as Moodle describes them; the same on the four databases is in
 * tests/Integration/Database.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class RequiredColumnTest extends TestCase
{
    #[Test]
    #[DataProvider('statements')]
    public function aWriteThatLeavesOutARequiredTextIsRefusedBeforeTheDatabase(string $sql): void
    {
        $db = $this->database();
        $db->expects($this->never())->method('execute');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('The column "name" is required');

        (new MoodleConnectionAdapter($db, 'local_test', null, []))->execute($sql, [1]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statements(): iterable
    {
        yield 'one row' => ['INSERT INTO {local_test_item} (amount) VALUES (?)'];

        yield 'quoted, on more lines' => ["insert into {local_test_item}\n  (`amount`, \"other\")\n values (?, 1)"];

        yield 'from a reading' => ['INSERT INTO {local_test_item} (amount) SELECT id FROM {local_test_item} WHERE id = ?'];
    }

    /**
     * @param array<string, mixed> $record
     */
    #[Test]
    #[TestWith([['amount' => 1]])]
    #[TestWith([['NAME' => 'x']], 'Moodle leaves out a key in another case')]
    public function aRecordThatLeavesItOutIsRefusedToo(array $record): void
    {
        $db = $this->database();
        $db->expects($this->never())->method('insert_record');

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('The column "name" is required');

        (new MoodleConnectionAdapter($db, 'local_test', null, []))->insert('item', $record);
    }

    #[Test]
    public function anEmptyTextThatTheCodeGivesAndTheOtherColumnsAreSaved(): void
    {
        $db = $this->database();
        $db->expects($this->once())->method('insert_record')->willReturn(7);
        $db->expects($this->once())->method('execute')->willReturn(true);
        $adapter = new MoodleConnectionAdapter($db, 'local_test', null, []);

        // "name" has no default that somebody chose, and "note" is not required.
        self::assertSame(7, $adapter->insert('item', ['name' => '']));
        $adapter->execute('INSERT INTO {local_test_item} (Name) VALUES (?)', ['']);
    }

    private function database(): moodle_database
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_dbfamily')->willReturn('mysql');
        $db->method('start_delegated_transaction')->willReturn(new moodle_transaction());
        $db->method('get_field_sql')->willReturn('1');
        $db->method('get_columns')->with('local_test_item')->willReturn([
            'id' => (object) ['not_null' => true, 'has_default' => false, 'default_value' => null],
            'name' => (object) ['not_null' => true, 'has_default' => true, 'default_value' => ''],
            'state' => (object) ['not_null' => true, 'has_default' => true, 'default_value' => 'open'],
            'amount' => (object) ['not_null' => true, 'has_default' => true, 'default_value' => '0'],
            'note' => (object) ['not_null' => false, 'has_default' => true, 'default_value' => ''],
            'other' => (object) ['not_null' => false, 'has_default' => false, 'default_value' => null],
        ]);

        return $db;
    }
}
