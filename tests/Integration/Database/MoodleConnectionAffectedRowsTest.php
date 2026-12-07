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

use dml_exception;
use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * What the shared kit does not pin: the count of an UPDATE that writes the
 * values a row already holds (changed rows on the mysql family), and the guard
 * against Moodle's query log on the families that read the count with a
 * second query. It also runs updateOrInsert() on an identical row through the
 * logical table name: the shared kit hands QueryBuilder::on() the dialect's
 * `{table}` form, which the builder refuses, so that kit case is excluded on
 * Moodle until the kit passes the logical name.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class MoodleConnectionAffectedRowsTest extends TestCase
{
    private const string TABLE = '{local_test_middag_kit_counts}';

    private moodle_database $db;

    protected function setUp(): void
    {
        global $DB;

        $this->db = $DB;
        $this->db->execute('DROP TABLE IF EXISTS ' . self::TABLE);
        $this->db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(50) NOT NULL)');
        $this->db->execute('INSERT INTO ' . self::TABLE . " (id, name) VALUES (1, 'same')");
    }

    protected function tearDown(): void
    {
        $this->db->execute('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    #[Test]
    public function anUpdateOfAnIdenticalRowCountsChangedRowsOnMysqlAndMatchedRowsElsewhere(): void
    {
        $count = (new MoodleConnectionAdapter($this->db, 'local_test', null, []))
            ->execute('UPDATE ' . self::TABLE . ' SET name = :name WHERE id = :id', ['name' => 'same', 'id' => 1]);

        if ($this->db->get_dbfamily() === 'mysql') {
            // Changed rows (0) without CLIENT_FOUND_ROWS, matched rows (1) with it.
            $this->assertContains($count, [0, 1]);
            fwrite(STDERR, \sprintf("[mysql family] UPDATE of an identical row counted %d.\n", $count));
        } else {
            $this->assertSame(1, $count);
        }
    }

    #[Test]
    public function updateOrInsertOfAnIdenticalRowSucceedsWithoutASecondRow(): void
    {
        $adapter = new MoodleConnectionAdapter($this->db, 'local_test', null, []);

        $this->assertTrue(QueryBuilder::on($adapter, 'middag_kit_counts')->updateOrInsert(['id' => 1], ['name' => 'same']));
        $this->assertSame(1, (int) $this->db->count_records_sql('SELECT COUNT(*) FROM ' . self::TABLE));
    }

    #[Test]
    public function aLowLogslowRefusesTheCountOnTheSecondQueryFamiliesAndRollsBack(): void
    {
        $adapter = new MoodleConnectionAdapter($this->db, 'local_test', null, ['logslow' => 0.000000001]);
        $sql = 'UPDATE ' . self::TABLE . ' SET name = :name WHERE id = :id';

        if ($this->db->get_dbfamily() === 'postgres') {
            $this->assertSame(1, $adapter->execute($sql, ['name' => 'pg', 'id' => 1]), 'postgres reads the count in the same statement.');

            return;
        }

        try {
            $adapter->execute($sql, ['name' => 'changed', 'id' => 1]);
            $this->fail('The count was returned although the statement was slow enough to be logged.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertStringContainsString('logslow', $middagPersistenceException->getMessage());
        }

        $this->assertSame('same', $this->db->get_field_sql('SELECT name FROM ' . self::TABLE . ' WHERE id = 1'), 'The refused statement was rolled back.');
    }

    #[Test]
    public function theConnectionsOwnDboptionsDecideTheGuard(): void
    {
        $options = $this->db->export_dbconfig()->dboptions ?? [];
        $logslow = (float) ($options['logslow'] ?? 0);
        $guarded = !empty($options['logall']) || ($logslow > 0 && $logslow < 0.001);
        $adapter = new MoodleConnectionAdapter($this->db, 'local_test');
        $sql = 'DELETE FROM ' . self::TABLE . ' WHERE id = :id';

        if (!$guarded || $this->db->get_dbfamily() === 'postgres') {
            $this->assertSame(1, $adapter->execute($sql, ['id' => 1]));

            return;
        }

        $this->expectException(MiddagPersistenceException::class);
        $adapter->execute($sql, ['id' => 1]);
    }

    #[Test]
    public function aDuplicateKeyIsAPersistenceExceptionWithMoodlesExceptionAsPrevious(): void
    {
        $adapter = new MoodleConnectionAdapter($this->db, 'local_test', null, []);

        try {
            $adapter->execute('INSERT INTO ' . self::TABLE . " (id, name) VALUES (1, 'again')");
            $this->fail('A duplicate key was accepted.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertInstanceOf(dml_exception::class, $middagPersistenceException->getPrevious());
        }

        $this->assertSame(1, (int) $this->db->count_records_sql('SELECT COUNT(*) FROM ' . self::TABLE));
    }

    #[Test]
    public function aFailedDdlIsAPersistenceExceptionWithMoodlesExceptionAsPrevious(): void
    {
        try {
            (new MoodleConnectionAdapter($this->db, 'local_test', null, []))->execute('DROP TABLE {middag_kit_missing}');
            $this->fail('Dropping a missing table succeeded.');
        } catch (MiddagPersistenceException $middagPersistenceException) {
            $this->assertInstanceOf(dml_exception::class, $middagPersistenceException->getPrevious());
        }
    }

    #[Test]
    public function aTrailingLineCommentDoesNotSwallowTheCount(): void
    {
        $count = (new MoodleConnectionAdapter($this->db, 'local_test', null, []))
            ->execute('DELETE FROM ' . self::TABLE . ' WHERE id = :id -- the claim', ['id' => 1]);

        $this->assertSame(1, $count);
    }
}
