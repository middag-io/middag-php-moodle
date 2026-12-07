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

use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Upserts and row locks on the site's engine, past what the shared kit pins:
 * a failing upsert is an exception (and on mssql leaves NOCOUNT as it was),
 * DO NOTHING keeps the first of two rows with the same key, as postgres does,
 * and a locked read over a join locks and returns the joined row.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleUpsertAndLockTest extends TestCase
{
    private const string ITEMS = 'middag_kit_upsert';

    private const string NOTES = 'middag_kit_notes';

    private moodle_database $db;

    private MoodleConnectionAdapter $adapter;

    protected function setUp(): void
    {
        global $DB;

        $this->db = $DB;
        $this->adapter = new MoodleConnectionAdapter($DB, 'local_test', null, []);
        $this->tearDown();
        $this->db->execute('CREATE TABLE ' . $this->table(self::ITEMS) . ' (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(50) NOT NULL)');
        $this->db->execute('CREATE TABLE ' . $this->table(self::NOTES) . ' (id INTEGER NOT NULL PRIMARY KEY, note VARCHAR(50) NOT NULL)');
    }

    protected function tearDown(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS ' . $this->table(self::ITEMS));
        $this->db->execute('DROP TABLE IF EXISTS ' . $this->table(self::NOTES));
    }

    #[Test]
    public function aFailingUpsertIsAnExceptionAndLeavesTheSessionAsItWas(): void
    {
        $mssql = $this->db->get_dbfamily() === 'mssql';
        $nocount = $mssql ? $this->nocount() : null;

        try {
            QueryBuilder::on($this->adapter, self::ITEMS)->upsert([['id' => 1, 'name' => null]], 'id');
            $this->fail('A NULL into a NOT NULL column was accepted.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertNotNull($middagPersistenceException->getPrevious());
        }

        $this->assertSame(0, $this->rows());

        if ($mssql) {
            $this->assertSame($nocount, $this->nocount(), 'NOCOUNT is back to what it was.');
        }
    }

    #[Test]
    public function anUpsertIntoAMissingTableIsAnExceptionAndLeavesTheSessionAsItWas(): void
    {
        $mssql = $this->db->get_dbfamily() === 'mssql';
        $nocount = $mssql ? $this->nocount() : null;
        $sql = 'INSERT INTO {middag_kit_missing} (id, name) VALUES (?, ?)' . $this->adapter->dialect()->upsertClause(['id'], []);

        try {
            $this->adapter->execute($sql, [1, 'x']);
            $this->fail('An upsert into a missing table succeeded.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertNotNull($middagPersistenceException->getPrevious());
        }

        if ($mssql) {
            $this->assertSame($nocount, $this->nocount(), 'NOCOUNT is back to what it was.');
        }
    }

    #[Test]
    public function doNothingKeepsEveryRowWithANullKey(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS ' . $this->table(self::NOTES));
        $this->db->execute('CREATE TABLE ' . $this->table(self::NOTES) . ' (id INTEGER NULL, note VARCHAR(50) NOT NULL)');
        $this->db->execute('CREATE UNIQUE INDEX middag_kit_notes_id ON ' . $this->table(self::NOTES) . ' (id)' . ($this->db->get_dbfamily() === 'mssql' ? ' WHERE id IS NOT NULL' : ''));

        QueryBuilder::on($this->adapter, self::NOTES)->upsert([['id' => null, 'note' => 'a'], ['id' => null, 'note' => 'b']], 'id', []);

        $this->assertSame(2, (int) $this->db->count_records_sql('SELECT COUNT(*) FROM ' . $this->table(self::NOTES)));
    }

    #[Test]
    public function doNothingKeepsTheFirstOfTwoRowsWithTheSameKey(): void
    {
        QueryBuilder::on($this->adapter, self::ITEMS)->upsert([['id' => 1, 'name' => 'first'], ['id' => 1, 'name' => 'second'], ['id' => 2, 'name' => 'other']], 'id', []);

        $this->assertSame(2, $this->rows());
        $this->assertSame('first', $this->db->get_field_sql('SELECT name FROM ' . $this->table(self::ITEMS) . ' WHERE id = 1'));
    }

    #[Test]
    public function aLockedReadOverAJoinReturnsTheJoinedRow(): void
    {
        $this->db->execute('INSERT INTO ' . $this->table(self::ITEMS) . " (id, name) VALUES (1, 'item')");
        $this->db->execute('INSERT INTO ' . $this->table(self::NOTES) . " (id, note) VALUES (1, 'note')");

        $lock = $this->adapter->dialect()->lockClause('update');
        $sql = 'SELECT i.name, n.note FROM ' . $this->table(self::ITEMS) . ' i JOIN ' . $this->table(self::NOTES) . ' n ON n.id = i.id WHERE i.id = :id' . $lock;

        $row = $this->adapter->transaction(static fn (ConnectionAdapterInterface $c): ?array => $c->fetch($sql, ['id' => 1]));

        $this->assertSame(['name' => 'item', 'note' => 'note'], $row);
    }

    #[Test]
    public function aLockedReadOverAJoinAndACommaSourceRuns(): void
    {
        $this->db->execute('INSERT INTO ' . $this->table(self::ITEMS) . " (id, name) VALUES (1, 'item')");
        $this->db->execute('INSERT INTO ' . $this->table(self::NOTES) . " (id, note) VALUES (1, 'note')");

        $sql = 'SELECT i.name, n.note, m.note AS other FROM ' . $this->table(self::ITEMS) . ' i JOIN ' . $this->table(self::NOTES) . ' n ON n.id = i.id, ' . $this->table(self::NOTES) . ' m'
            . ' WHERE m.id = i.id AND i.id = :id' . $this->adapter->dialect()->lockClause('update');

        $row = $this->adapter->transaction(static fn (ConnectionAdapterInterface $c): ?array => $c->fetch($sql, ['id' => 1]));

        $this->assertSame(['name' => 'item', 'note' => 'note', 'other' => 'note'], $row);
    }

    #[Test]
    public function distinctReadsPageOnEveryEngine(): void
    {
        $this->db->execute('INSERT INTO ' . $this->table(self::ITEMS) . " (id, name) VALUES (1, 'same'), (2, 'same'), (3, 'other')");
        $query = QueryBuilder::on($this->adapter, self::ITEMS)->select('name')->distinct();

        $this->assertNotNull($query->first());
        $this->assertTrue($query->exists());
        $this->assertCount(1, $query->paginate(2, 1)->items());
    }

    #[Test]
    public function aLimitedUnionRunsOnEveryEngine(): void
    {
        $this->db->execute('INSERT INTO ' . $this->table(self::ITEMS) . " (id, name) VALUES (1, 'a'), (2, 'b')");
        $this->db->execute('INSERT INTO ' . $this->table(self::NOTES) . " (id, note) VALUES (3, 'c')");

        $notes = QueryBuilder::on($this->adapter, self::NOTES)->select('id');

        $rows = QueryBuilder::on($this->adapter, self::ITEMS)->select('id')->union($notes)->limit(2)->get();

        $this->assertCount(2, $rows);
    }

    #[Test]
    public function aUnionMemberWithItsOwnLimitNeedsItsOwnOrderOnMssql(): void
    {
        $this->db->execute('INSERT INTO ' . $this->table(self::ITEMS) . " (id, name) VALUES (1, 'a')");
        $this->db->execute('INSERT INTO ' . $this->table(self::NOTES) . " (id, note) VALUES (2, 'b'), (3, 'c')");

        $unordered = QueryBuilder::on($this->adapter, self::ITEMS)->select('id')->union(QueryBuilder::on($this->adapter, self::NOTES)->select('id')->limit(1));
        $ordered = QueryBuilder::on($this->adapter, self::ITEMS)->select('id')->union(QueryBuilder::on($this->adapter, self::NOTES)->select('id')->orderBy('id')->limit(1));

        $this->assertCount(2, $ordered->get());

        if ($this->db->get_dbfamily() !== 'mssql') {
            $this->assertCount(2, $unordered->get());

            return;
        }

        $this->expectException(MiddagPersistenceException::class);
        $this->expectExceptionMessage('needs its own ORDER BY');
        $unordered->get();
    }

    /**
     * The braced physical name of a logical table: the plugin's component
     * prefix is part of it.
     */
    private function table(string $logical): string
    {
        return $this->adapter->dialect()->table($logical);
    }

    private function rows(): int
    {
        return (int) $this->db->count_records_sql('SELECT COUNT(*) FROM ' . $this->table(self::ITEMS));
    }

    private function nocount(): int
    {
        return (int) $this->db->get_field_sql('SELECT @@OPTIONS & 512 AS n');
    }
}
