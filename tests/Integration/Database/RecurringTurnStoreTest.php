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

use Middag\Framework\Bus\Conformance\RecurringTurnStoreConformanceTestCase;
use Middag\Framework\Bus\Contract\RecurringTurnStoreInterface;
use Middag\Moodle\Bus\MoodleRecurringTurnStore;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The framework's kit of the store of the turns, on a real database, and the
 * same place changed by many processes at once.
 *
 * @internal
 */
#[CoversClass(MoodleRecurringTurnStore::class)]
final class RecurringTurnStoreTest extends RecurringTurnStoreConformanceTestCase
{
    private const string COMPONENT = 'local_fixtureone';

    protected function setUp(): void
    {
        $this->clear();
    }

    protected function tearDown(): void
    {
        $this->clear();
    }

    #[Test]
    public function ofManyProcessesOneChangesItEachTime(): void
    {
        $processes = [];

        for ($i = 0; $i < 6; ++$i) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, __DIR__ . '/../Probe/swap-turns.php', '25'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $processes[] = [$process, $pipes];
        }

        $created = 0;

        foreach ($processes as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            self::assertSame(0, proc_close($process), $output . $errors);
            $created += (int) substr(trim($output), -1);
        }

        self::assertSame(1, $created);
        self::assertSame('150', $this->createStore()->get('ffffffff'), 'no change was written over another');
    }

    #[Test]
    public function theCaseOfTheTextCounts(): void
    {
        $store = $this->createStore();
        $store->swap('ffffffff', null, 'a');

        self::assertFalse($store->swap('ffffffff', 'A', 'b'));
        self::assertTrue($store->swap('ffffffff', 'a', 'a'), 'the same text');
        self::assertFalse($store->swap('ffffffff', 'b', 'b'));
    }

    /**
     * Moodle writes the queries of such a site in a table, between the statement
     * and the count of its rows. The turn that was there before counts too.
     *
     * @param array<string, bool|float> $options
     */
    #[Test]
    #[DataProvider('logs')]
    public function aSiteThatLogsItsQueriesChangesAndEndsTheTurn(array $options): void
    {
        global $CFG, $DB;

        $this->createStore()->swap('ffffffff', null, 'before');
        $site = $DB;
        $last = (int) $DB->get_field_sql('SELECT MAX(id) FROM {log_queries}');

        try {
            $DB = moodle_database::get_driver_instance($CFG->dbtype, $CFG->dblibrary);
            $DB->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $options + $CFG->dboptions);
            $store = $this->createStore();

            self::assertFalse($store->swap('ffffffff', 'another', null));
            self::assertTrue($store->swap('ffffffff', 'before', 'after'));
            self::assertSame('after', $store->get('ffffffff'));
            self::assertTrue($store->swap('ffffffff', 'after', null));
            self::assertNull($store->get('ffffffff'));
            self::assertTrue($store->swap('ffffffff', null, 'next'));
            self::assertFalse($store->swap('ffffffff', null, 'late'));
            self::assertGreaterThan($last, (int) $DB->get_field_sql('SELECT MAX(id) FROM {log_queries}'), 'the site does log');
        } finally {
            $DB->dispose();
            $DB = $site;
            $DB->delete_records_select('log_queries', 'id > ?', [$last]);
        }
    }

    /**
     * @return iterable<string, array{array<string, bool|float>}>
     */
    public static function logs(): iterable
    {
        yield 'every query' => [['logall' => true]];

        yield 'the slow ones, and all are' => [['logslow' => 0.0000001]];
    }

    protected function createStore(): RecurringTurnStoreInterface
    {
        global $DB;

        return new MoodleRecurringTurnStore(self::COMPONENT, new MoodleConnectionAdapter($DB, self::COMPONENT));
    }

    private function clear(): void
    {
        global $DB;

        $DB->delete_records_select('config_plugins', 'plugin = ? AND ' . $DB->sql_like('name', '?'), [self::COMPONENT, 'middag_turn_%']);
    }
}
