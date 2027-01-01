<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Database;

use Middag\Framework\Exception\MiddagPersistenceException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use xmldb_table;

/**
 * A required column that a write leaves out, in a table that Moodle creates:
 * it gives a short text an empty default, so the database would save it empty.
 * A number and a long text have none, and the database refuses.
 *
 * @internal
 */
#[CoversClass(MoodleConnectionAdapter::class)]
final class RequiredColumnTest extends TestCase
{
    private const array ROW = ['name' => 'n', 'amount' => 5, 'body' => 'b', 'state' => 'closed'];

    private MoodleConnectionAdapter $adapter;

    private xmldb_table $table;

    protected function setUp(): void
    {
        global $DB;

        $this->table = new xmldb_table('local_test_required');
        $this->table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $this->table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $this->table->add_field('amount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $this->table->add_field('body', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $this->table->add_field('state', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'open');
        $this->table->add_field('note', XMLDB_TYPE_CHAR, '20');
        $this->table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $this->tearDown();
        $DB->get_manager()->create_table($this->table);
        $this->adapter = new MoodleConnectionAdapter($DB, 'local_test');
    }

    protected function tearDown(): void
    {
        global $DB;

        if ($DB->get_manager()->table_exists($this->table)) {
            $DB->get_manager()->drop_table($this->table);
        }
    }

    #[Test]
    #[DataProvider('required')]
    public function aRowWithoutItIsNotSaved(string $column): void
    {
        global $DB;

        $row = array_diff_key(self::ROW, [$column => 1]);
        $sql = sprintf('INSERT INTO {local_test_required} (%s) VALUES (%s)', implode(', ', array_keys($row)), implode(', ', array_fill(0, \count($row), '?')));

        foreach ([fn (): int => $this->adapter->insert('required', $row), fn (): int => $this->adapter->execute($sql, array_values($row))] as $write) {
            try {
                $write();
                self::fail('The row was saved without the column.');
            } catch (MiddagPersistenceException) {
                self::assertSame(0, $DB->count_records('local_test_required'));
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function required(): iterable
    {
        yield 'a short text' => ['name'];

        yield 'a number' => ['amount'];

        yield 'a long text' => ['body'];
    }

    #[Test]
    public function whatIsNotRequiredTakesItsDefaultAndAnEmptyTextIsAValue(): void
    {
        global $DB;

        $id = $this->adapter->insert('required', ['name' => ''] + array_diff_key(self::ROW, ['state' => 1]));
        $row = (array) $DB->get_record('local_test_required', ['id' => $id], '*', MUST_EXIST);

        self::assertSame(['', 'open', null], [trim((string) $row['name']), $row['state'], $row['note']]);
    }
}
