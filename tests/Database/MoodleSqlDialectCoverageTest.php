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

use InvalidArgumentException;
use Middag\Framework\Database\Contract\SqlDialectInterface;
use Middag\Moodle\Database\MoodleSqlDialect;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Test MoodleSqlDialect.
 *
 * Covers table() (component prefix and bracing), the inClause()/compareText() delegations to the
 * moodle_database stub (tests/bootstrap.php) and the database-family choice of
 * the LIMIT/OFFSET, upsert and lock idioms.
 *
 * @internal
 */
#[CoversClass(MoodleSqlDialect::class)]
final class MoodleSqlDialectCoverageTest extends TestCase
{
    private MoodleSqlDialect $dialect;

    protected function setUp(): void
    {
        $this->dialect = new MoodleSqlDialect(new moodle_database(), 'local_test');
    }

    #[Test]
    public function tableGivesTheLogicalNameTheComponentPrefixInBraces(): void
    {
        $this->assertSame('{local_test_middag_items}', $this->dialect->table('middag_items'));
    }

    #[Test]
    #[DataProvider('componentTables')]
    public function tableFollowsMoodlesPluginTableNames(string $component, string $logical, string $physical): void
    {
        $this->assertSame($physical, (new MoodleSqlDialect(new moodle_database(), $component))->table($logical));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function componentTables(): iterable
    {
        yield 'local plugin' => ['local_middaghelpdesk', 'helpdesk_tickets', '{local_middaghelpdesk_helpdesk_tickets}'];

        yield 'activity module: the module name' => ['mod_journal', 'entries', '{journal_entries}'];

        yield 'block' => ['block_recent', 'items', '{block_recent_items}'];

        yield 'plugin name with an underscore' => ['tool_my_tool', 'log', '{tool_my_tool_log}'];

        yield 'mod whose name has an underscore' => ['mod_my_mod', 'log', '{my_mod_log}'];
    }

    #[Test]
    #[DataProvider('notLogicalNames')]
    public function tableRefusesANameThatIsNotLogical(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bare logical name');

        $this->dialect->table($name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notLogicalNames(): iterable
    {
        yield 'empty' => [''];

        yield 'braced' => ['{items}'];

        yield 'schema-qualified' => ['public.items'];

        yield 'upper case' => ['Items'];

        yield 'leading digit' => ['1items'];

        yield 'trailing newline' => ["items\n"];

        yield 'injection' => ['items; DROP TABLE x'];
    }

    #[Test]
    #[DataProvider('notComponents')]
    public function constructorRefusesANameThatIsNotAComponent(string $component): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a Moodle component');

        new MoodleSqlDialect(new moodle_database(), $component);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notComponents(): iterable
    {
        yield 'empty' => [''];

        yield 'no plugin name' => ['local'];

        yield 'no type' => ['_example'];

        yield 'upper case' => ['Local_example'];

        yield 'trailing newline' => ["local_example\n"];
    }

    #[Test]
    public function aNameThatAlreadyCarriesThePrefixIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already starts with the plugin\'s table prefix "local_test_"; pass the logical name');

        $this->dialect->table('local_test_items');
    }

    #[Test]
    public function aModulesPrefixIsRefusedToo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('table prefix "journal_"');

        (new MoodleSqlDialect(new moodle_database(), 'mod_journal'))->table('journal_entries');
    }

    #[Test]
    public function aCoreTableNameIsTheLogicalNameOfAPluginTable(): void
    {
        $this->assertSame('{local_x_user}', (new MoodleSqlDialect(new moodle_database(), 'local_x'))->table('user'));
    }

    #[Test]
    public function thePhysicalNameMayHaveFiftyThreeCharacters(): void
    {
        // local_test_ is 11 characters: 42 more make 53.
        $logical = str_repeat('a', 42);

        $this->assertSame('{local_test_' . $logical . '}', $this->dialect->table($logical));
    }

    #[Test]
    public function aPhysicalNameAboveMoodlesLimitIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has 54 characters, above the 53 Moodle allows');

        $this->dialect->table(str_repeat('a', 43));
    }

    #[Test]
    public function inClauseWithEmptyValuesEmitsNeverTruePredicate(): void
    {
        $this->assertSame(['IN (NULL)', []], $this->dialect->inClause([]));
    }

    #[Test]
    public function inClauseDelegatesToGetInOrEqual(): void
    {
        [$sql, $params] = $this->dialect->inClause([1, 2], 'q');

        $this->assertSame('IN (:q1, :q2)', $sql);
        $this->assertSame(['q1' => 1, 'q2' => 2], $params);
    }

    #[Test]
    public function compareTextDelegatesToDbHelper(): void
    {
        $this->assertSame('CAST(col AS TEXT)', $this->dialect->compareText('col'));
    }

    #[Test]
    public function postgresEmitsLimitAllAndOnConflict(): void
    {
        $dialect = $this->dialectFor('postgres');

        $this->assertSame(' LIMIT ALL OFFSET 5', $dialect->limitOffset(null, 5));
        $this->assertSame(' LIMIT 10 OFFSET 5', $dialect->limitOffset(10, 5));
        $this->assertSame(' LIMIT 10', $dialect->limitOffset(10, null));
        $this->assertSame('', $dialect->limitOffset(null, null));
        $this->assertSame(
            ' ON CONFLICT ("a", "b") DO UPDATE SET "c" = excluded."c", "d" = excluded."d"',
            $dialect->upsertClause(['a', 'b'], ['c', 'd']),
        );
        $this->assertSame(' ON CONFLICT ("a") DO NOTHING', $dialect->upsertClause(['a'], []));
        $this->assertSame(' FOR SHARE', $dialect->lockClause('share'));
        $this->assertSame(' FOR UPDATE', $dialect->lockClause('update'));
        $this->assertTrue($dialect->supportsUpsert());
    }

    #[Test]
    public function quoteIdentifierLeavesTheNameToMoodleDml(): void
    {
        $this->assertSame('user', $this->dialectFor('pgsql')->quoteIdentifier('user'));
    }

    #[Test]
    public function mysqlFamilyEmitsTheMysqlIdioms(): void
    {
        $dialect = $this->dialectFor('mysql');

        $this->assertSame(' LIMIT 18446744073709551615 OFFSET 5', $dialect->limitOffset(null, 5));
        $this->assertSame(' ON DUPLICATE KEY UPDATE `c` = VALUES(`c`)', $dialect->upsertClause(['a'], ['c']));
        $this->assertTrue($dialect->supportsUpsert());
    }

    #[Test]
    public function anUnhandledFamilyDoesNotSupportUpsert(): void
    {
        $this->assertFalse($this->dialectFor('oracle')->supportsUpsert());
    }

    #[Test]
    #[DataProvider('mssqlBounds')]
    public function mssqlPaginatesWithOffsetFetch(?int $limit, ?int $offset, string $expected): void
    {
        $this->assertSame($expected, $this->dialectFor('mssql')->limitOffset($limit, $offset));
    }

    /** @return iterable<string, array{?int, ?int, string}> */
    public static function mssqlBounds(): iterable
    {
        yield 'none' => [null, null, ''];

        yield 'limit' => [10, null, ' OFFSET 0 ROWS FETCH NEXT 10 ROWS ONLY'];

        yield 'limit and offset' => [10, 20, ' OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY'];

        yield 'offset only' => [null, 5, ' OFFSET 5 ROWS'];

        yield 'zero offset' => [3, 0, ' OFFSET 0 ROWS FETCH NEXT 3 ROWS ONLY'];

        yield 'limit zero' => [0, null, ' OFFSET 0 ROWS FETCH NEXT 0 ROWS ONLY'];
    }

    #[Test]
    public function mssqlLocksWithTableHints(): void
    {
        $dialect = $this->dialectFor('mssql');

        $this->assertSame(' WITH (UPDLOCK, ROWLOCK)', $dialect->lockClause('update'));
        $this->assertSame(' WITH (HOLDLOCK, ROWLOCK)', $dialect->lockClause('share'));
    }

    #[Test]
    public function mssqlWritesTheConflictClauseTheAdapterRunsAsAMerge(): void
    {
        $dialect = $this->dialectFor('mssql');

        $this->assertTrue($dialect->supportsUpsert());
        $this->assertSame(' ON CONFLICT (a, b) DO UPDATE SET c = excluded.c, d = excluded.d', $dialect->upsertClause(['a', 'b'], ['c', 'd']));
        $this->assertSame(' ON CONFLICT (a) DO NOTHING', $dialect->upsertClause(['a'], []));
    }

    #[Test]
    public function mssqlRefusesAColumnThatIsNotAName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->dialectFor('mssql')->upsertClause(['a; DROP TABLE x'], ['c']);
    }

    #[Test]
    public function implementsSqlDialectInterface(): void
    {
        $this->assertInstanceOf(SqlDialectInterface::class, $this->dialect);
    }

    private function dialectFor(string $family): MoodleSqlDialect
    {
        $db = $this->createMock(moodle_database::class);
        $db->method('get_dbfamily')->willReturn($family);

        return new MoodleSqlDialect($db, 'local_test');
    }
}
