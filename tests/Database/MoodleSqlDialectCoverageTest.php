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
 * Covers table() bracing, the inClause()/compareText() delegations to the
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
        $this->dialect = new MoodleSqlDialect(new moodle_database());
    }

    #[Test]
    public function tableWrapsLogicalNameInBraces(): void
    {
        $this->assertSame('{middag_items}', $this->dialect->table('middag_items'));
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

        return new MoodleSqlDialect($db);
    }
}
