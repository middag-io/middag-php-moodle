<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cache;

use Middag\Framework\Exception\MiddagInfrastructureException;
use Middag\Moodle\Cache\MoodleMucAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * An empty namespace purges the area; a namespace uses versioning and leaves
 * another namespace intact.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleMucAdapterClearTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_cache_store'] = [];
        $GLOBALS['__middag_test_cache_simple_keys'] = true;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws'], $GLOBALS['__middag_test_cache_refuses'], $GLOBALS['__middag_test_cache_set_throws']);
    }

    #[Test]
    public function anEmptyNamespacePurgesTheArea(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('k')->set('v'));

        self::assertTrue($adapter->clear());

        self::assertFalse($adapter->hasItem('k'));
    }

    #[Test]
    public function aNamespaceUsesVersioningAndLeavesAnotherNamespaceIntact(): void
    {
        $one = new MoodleMucAdapter('local_example', 'items', 'one');
        $two = new MoodleMucAdapter('local_example', 'items', 'two');
        $one->save($one->getItem('k')->set('1'));
        $two->save($two->getItem('k')->set('2'));

        self::assertTrue($one->clear());

        self::assertFalse($one->hasItem('k'));
        self::assertTrue($two->hasItem('k'));
        self::assertSame('2', $two->getItem('k')->get());
    }

    #[Test]
    public function aPrefixOnAPoolWithoutNamespaceDeletesNothingAndReportsFalse(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('k')->set('v'));

        self::assertFalse($adapter->clear('prefix'));

        self::assertTrue($adapter->hasItem('k'));
        self::assertSame('v', $adapter->getItem('k')->get());
    }

    /**
     * @param list<string> $refuses what the store does not do
     */
    #[Test]
    #[DataProvider('storesThatKeepTheArea')]
    public function aPurgeThatTookNothingOutAnswersFalseWithTheCause(array $refuses, string $cause): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('k')->set('v'));
        $before = $GLOBALS['__middag_test_cache_store'];
        $adapter->setLogger($log = $this->log());
        $GLOBALS['__middag_test_cache_refuses'] = $refuses;

        self::assertFalse($adapter->clear());

        self::assertSame($before, $GLOBALS['__middag_test_cache_store'], 'nothing of the check is left');
        self::assertCount(1, $log->lines);
        self::assertStringContainsString($cause, $log->lines[0][0]);
        self::assertInstanceOf(MiddagInfrastructureException::class, $log->lines[0][1]['exception']);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function storesThatKeepTheArea(): iterable
    {
        yield 'it kept them' => [['purge'], 'kept its entries'];

        yield 'it takes no entry' => [['purge', 'set'], 'took no entry'];
    }

    #[Test]
    public function aStoreThatFailsOnTheCheckIsStillPurged(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('k')->set('v'));
        $adapter->setLogger($log = $this->log());
        $GLOBALS['__middag_test_cache_set_throws'] = true;

        self::assertFalse($adapter->clear(), 'nothing says that it was purged');

        self::assertSame([], $GLOBALS['__middag_test_cache_store']);
        self::assertStringContainsString('cache set failed', $log->lines[0][0]);
    }

    #[Test]
    public function anEntryThatTheStoreDoesNotDeleteIsReplacedByOneThatEnded(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('k')->set('v'));
        $adapter->setLogger($log = $this->log());
        $GLOBALS['__middag_test_cache_refuses'] = ['delete'];

        self::assertTrue($adapter->deleteItem('k'));
        self::assertFalse($adapter->hasItem('k'));
        self::assertSame([], $log->lines);
    }

    #[Test]
    public function anEntryThatIsNotThereLeavesNothingBehind(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');

        self::assertTrue($adapter->deleteItem('never_saved'));
        self::assertSame([], $GLOBALS['__middag_test_cache_store']);
    }

    private function log(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{string, array<string, mixed>}> */
            public array $lines = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->lines[] = [(string) $message, $context];
            }
        };
    }
}
