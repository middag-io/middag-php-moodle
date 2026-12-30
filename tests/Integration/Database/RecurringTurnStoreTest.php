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
use PHPUnit\Framework\Attributes\CoversClass;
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
