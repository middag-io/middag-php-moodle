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
use Psr\Log\NullLogger;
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
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws'], $GLOBALS['__middag_test_cache_refuses'], $GLOBALS['__middag_test_cache_set_throws'], $GLOBALS['__middag_test_cache_stores'], $GLOBALS['__middag_test_cache_off']);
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

    #[Test]
    public function aStoreThatMoodleReplacedAnswersFalseAndIsToldOnce(): void
    {
        $GLOBALS['__middag_test_cache_stores'] = ['configured' => ['redis' => self::class, 'files' => self::class], 'opened' => ['files']];
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->setLogger($log = $this->log());
        $adapter->save($adapter->getItem('k')->set('v'));
        self::assertSame([], $log->lines, 'only a clearing says it');

        self::assertFalse($adapter->deleteItem('k'));
        self::assertFalse($adapter->clear());
        self::assertFalse($adapter->hasItem('k'), 'the store that Moodle gave is cleared');

        self::assertCount(1, $log->lines);
        self::assertSame(['local_example/items', 'redis'], [$log->lines[0][1]['area'], $log->lines[0][1]['store']]);
        self::assertArrayNotHasKey('exception', $log->lines[0][1], 'an exception pauses the whole pool');
    }

    /**
     * @param array<string, mixed> $stores
     */
    #[Test]
    #[DataProvider('storesThatAreAsTheyShouldBe')]
    public function aStoreThatIsAsItShouldBeIsNoFailure(array $stores): void
    {
        $GLOBALS['__middag_test_cache_stores'] = $stores;
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->setLogger($log = $this->log());

        self::assertTrue($adapter->deleteItem('k'));
        self::assertTrue($adapter->clear());
        self::assertSame([], $log->lines);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function storesThatAreAsTheyShouldBe(): iterable
    {
        yield 'every store is open' => [['configured' => ['redis' => self::class, 'files' => self::class], 'opened' => ['redis', 'files']]];

        yield 'the site has none for the area' => [['configured' => [], 'opened' => ['default_application']]];

        yield 'an upgrade turned the stores off' => [['configured' => ['redis' => self::class], 'opened' => [], 'off' => true]];

        yield 'Moodle is starting its cache' => [['configured' => ['redis' => self::class], 'opened' => [], 'initialising' => true]];

        yield 'the site has a factory of its own' => [['configured' => ['redis' => self::class], 'opened' => [], 'another' => true]];

        yield 'the store is not for this kind of area' => [['configured' => ['session' => StoreOfSessions::class], 'opened' => []]];

        yield 'this PHP has no extension for the store' => [['configured' => ['apcu' => StoreWithoutItsExtension::class], 'opened' => []]];
    }

    #[Test]
    #[DataProvider('namespaces')]
    public function aCacheThatMoodleTurnedOffHasNothingToClear(string $namespace): void
    {
        $GLOBALS['__middag_test_cache_off'] = true;
        $adapter = new MoodleMucAdapter('local_example', 'items', $namespace);
        $adapter->setLogger(new NullLogger());
        $adapter->saveDeferred($adapter->getItem('k')->set('v'));
        $adapter->setLogger($log = $this->log());

        self::assertTrue($adapter->clear());
        self::assertTrue($adapter->deleteItem('k'));
        self::assertTrue($adapter->commit(), 'what was not saved yet is gone');
        self::assertSame([], $log->lines);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namespaces(): iterable
    {
        yield 'the whole area' => [''];

        yield 'a namespace' => ['one'];
    }

    #[Test]
    public function theLogNamesTheEntryAlsoWhenTheKeysAreTriedOneByOne(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->save($adapter->getItem('kept')->set('v'));
        $adapter->setLogger($log = $this->log());
        $GLOBALS['__middag_test_cache_delete_throws'] = 1;
        $GLOBALS['__middag_test_cache_refuses'] = ['delete', 'set'];

        self::assertFalse($adapter->deleteItem('kept'));
        unset($GLOBALS['__middag_test_cache_delete_throws']);

        self::assertSame(['kept'], array_map(static fn (array $line): mixed => $line[1]['key'] ?? null, $log->lines));
    }

    // The test stands for a store of Moodle that this PHP can use.

    public static function are_requirements_met(): bool
    {
        return true;
    }

    public static function is_supported_mode(int $mode): bool
    {
        return $mode === 1;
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

/** @internal */
final class StoreOfSessions
{
    public static function are_requirements_met(): bool
    {
        return true;
    }

    public static function is_supported_mode(int $mode): bool
    {
        return $mode === 2;
    }
}

/** @internal */
final class StoreWithoutItsExtension
{
    public static function are_requirements_met(): bool
    {
        return false;
    }

    public static function is_supported_mode(int $mode): bool
    {
        return true;
    }
}
