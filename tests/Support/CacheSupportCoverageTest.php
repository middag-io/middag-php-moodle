<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use core_cache\cache as moodle_cache;
use Middag\Framework\Database\AfterCommitQueue;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Support\CacheSupport;
use moodle_database;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * CacheSupport wraps Moodle's core_cache\cache. The cache loader is a recording
 * double (tests/stubs/support/output-db.php) driven by $GLOBALS flags: setting a
 * throw flag lets each try/catch branch be reached without a Moodle runtime.
 *
 * @internal
 */
#[CoversClass(CacheSupport::class)]
final class CacheSupportCoverageTest extends TestCase
{
    private mixed $previousDb;

    protected function setUp(): void
    {
        $this->previousDb = $GLOBALS['DB'] ?? null;
        $GLOBALS['DB'] = null;
        $this->resetCacheGlobals();
    }

    protected function tearDown(): void
    {
        $GLOBALS['DB'] = $this->previousDb;
        $this->resetCacheGlobals();
    }

    #[Test]
    public function testMakeReturnsACacheLoader(): void
    {
        self::assertInstanceOf(moodle_cache::class, CacheSupport::make('local_example'));
    }

    #[Test]
    public function testMakeAcceptsAnExplicitComponentAndArea(): void
    {
        self::assertInstanceOf(moodle_cache::class, CacheSupport::make('local_other', 'mine'));
    }

    #[Test]
    public function testMakeReturnsNullWhenTheCacheApiThrows(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertNull(CacheSupport::make('local_example'));
    }

    #[Test]
    public function testGetOrSetResolvesAndStoresOnCacheMiss(): void
    {
        $called = false;
        $resolver = function () use (&$called): string {
            $called = true;

            return 'resolved';
        };

        self::assertSame('resolved', CacheSupport::getOrSet('local_example', 'k', $resolver));
        self::assertTrue($called);
        self::assertSame('resolved', $GLOBALS['__middag_test_cache_store']['k']);
    }

    #[Test]
    public function testGetOrSetReturnsCachedValueWithoutInvokingResolver(): void
    {
        $GLOBALS['__middag_test_cache_store']['k'] = 'cached';
        $called = false;

        $value = CacheSupport::getOrSet('local_example', 'k', function () use (&$called): string {
            $called = true;

            return 'fresh';
        });

        self::assertSame('cached', $value);
        self::assertFalse($called);
    }

    #[Test]
    public function testGetOrSetDoesTheWorkWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertSame('x', CacheSupport::getOrSet('local_example', 'k', fn (): string => 'x'));
    }

    #[Test]
    public function testGetOrSetMemoisesAFalseResolverResult(): void
    {
        // core_cache\cache::get() returns false for both a miss and a stored
        // false, so a naive `!== false` hit test would re-resolve forever. The
        // has()-based check must serve the stored false on the second call.
        $calls = 0;
        $resolver = function () use (&$calls): bool {
            ++$calls;

            return false;
        };

        self::assertFalse(CacheSupport::getOrSet('local_example', 'flag', $resolver));
        self::assertFalse(CacheSupport::getOrSet('local_example', 'flag', $resolver));
        self::assertSame(1, $calls);
    }

    #[Test]
    public function testGetOrSetDoesTheWorkWhenAReadOfTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_store']['k'] = 'v';
        $GLOBALS['__middag_test_cache_get_throws'] = true;

        self::assertSame('x', CacheSupport::getOrSet('local_example', 'k', fn (): string => 'x'));
    }

    #[Test]
    public function whatATransactionKeepsWaitsForItsCommitInOrder(): void
    {
        $queue = $this->transaction();
        $store = &$GLOBALS['__middag_test_cache_store'];
        $store = ['old' => 'before', 'gone' => 'before'];
        $queue->open();

        self::assertSame('inside', CacheSupport::getOrSet('local_example', 'old', static fn (): string => 'inside'));
        self::assertFalse(CacheSupport::get('local_example', 'old'), 'what is there may be of before the transaction');
        self::assertFalse(CacheSupport::has('local_example', 'old'));
        self::assertSame(['old' => false], CacheSupport::getMany('local_example', ['old']));
        self::assertTrue(CacheSupport::set('local_example', 'old', 'first'));
        self::assertTrue(CacheSupport::set('local_example', 'old', 'last'));
        self::assertTrue(CacheSupport::setMany('local_example', ['a' => 1, 'gone' => 'again']));
        self::assertTrue(CacheSupport::delete('local_example', 'gone'));
        self::assertSame(['old' => 'before', 'gone' => 'before'], $store, 'the others see nothing before the commit');

        $queue->commit();
        self::assertSame(['old' => 'last', 'a' => 1], $store);
    }

    #[Test]
    public function whatAnUndoneTransactionKeptIsDropped(): void
    {
        $queue = $this->transaction();
        $GLOBALS['__middag_test_cache_store'] = ['old' => 'before'];
        $queue->open();
        CacheSupport::set('local_example', 'old', 'undone');
        CacheSupport::purge('local_example');
        $queue->rollback();

        self::assertSame('before', CacheSupport::get('local_example', 'old'));
    }

    #[Test]
    public function aTransactionWhoseEndIsNotSeenKeepsNothing(): void
    {
        $this->transaction(true);
        $GLOBALS['__middag_test_cache_store'] = ['old' => 'before', 'other' => 1];

        self::assertFalse(CacheSupport::get('local_example', 'old'));
        self::assertTrue(CacheSupport::set('local_example', 'old', 'perhaps undone'));
        self::assertSame(['other' => 1], $GLOBALS['__middag_test_cache_store']);
        self::assertTrue(CacheSupport::setMany('local_example', ['other' => 2]));
        self::assertSame([], $GLOBALS['__middag_test_cache_store']);
    }

    #[Test]
    public function testGetOrSetGivesTheCallerTheErrorOfTheWork(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the work failed');

        CacheSupport::getOrSet('local_example', 'k', static fn (): string => throw new RuntimeException('the work failed'));
    }

    #[Test]
    public function testGetReturnsTheStoredValue(): void
    {
        $GLOBALS['__middag_test_cache_store']['k'] = 'v';

        self::assertSame('v', CacheSupport::get('local_example', 'k'));
    }

    #[Test]
    public function testGetReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::get('local_example', 'k'));
    }

    #[Test]
    public function testGetReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_get_throws'] = true;

        self::assertFalse(CacheSupport::get('local_example', 'k'));
    }

    #[Test]
    public function testSetStoresTheValueAndReturnsTrue(): void
    {
        self::assertTrue(CacheSupport::set('local_example', 'k', 'v'));
        self::assertSame('v', $GLOBALS['__middag_test_cache_store']['k']);
    }

    #[Test]
    public function testSetReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::set('local_example', 'k', 'v'));
    }

    #[Test]
    public function testSetReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_set_throws'] = true;

        self::assertFalse(CacheSupport::set('local_example', 'k', 'v'));
    }

    #[Test]
    public function testHasReturnsTrueWhenTheKeyIsPresent(): void
    {
        $GLOBALS['__middag_test_cache_store']['k'] = 'v';

        self::assertTrue(CacheSupport::has('local_example', 'k'));
    }

    #[Test]
    public function testHasReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::has('local_example', 'k'));
    }

    #[Test]
    public function testHasReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_has_throws'] = true;

        self::assertFalse(CacheSupport::has('local_example', 'k'));
    }

    #[Test]
    public function testDeleteRemovesTheKeyAndReturnsTrue(): void
    {
        $GLOBALS['__middag_test_cache_store']['k'] = 'v';

        self::assertTrue(CacheSupport::delete('local_example', 'k'));
        self::assertArrayNotHasKey('k', $GLOBALS['__middag_test_cache_store']);
    }

    #[Test]
    public function testDeleteReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::delete('local_example', 'k'));
    }

    #[Test]
    public function testDeleteReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_delete_throws'] = true;

        self::assertFalse(CacheSupport::delete('local_example', 'k'));
    }

    #[Test]
    public function testDeleteManyRemovesTheKeysAndReturnsTrue(): void
    {
        $GLOBALS['__middag_test_cache_store'] = ['a' => 1, 'b' => 2, 'c' => 3];

        self::assertTrue(CacheSupport::deleteMany('local_example', ['a', 'b']));
        self::assertSame(['c' => 3], $GLOBALS['__middag_test_cache_store']);
    }

    #[Test]
    public function testDeleteManyReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::deleteMany('local_example', ['a']));
    }

    #[Test]
    public function testDeleteManyReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_delete_many_throws'] = true;

        self::assertFalse(CacheSupport::deleteMany('local_example', ['a']));
    }

    #[Test]
    public function testDeleteManyReportsAPartialBackendFailure(): void
    {
        // delete_many() returns the count actually processed; 1 of 2 must
        // not read as success.
        $GLOBALS['__middag_test_cache_delete_many_result'] = 1;

        self::assertFalse(CacheSupport::deleteMany('local_example', ['a', 'b']));
    }

    #[Test]
    public function testGetManyReturnsTheFoundEntries(): void
    {
        $GLOBALS['__middag_test_cache_get_many'] = ['a' => 1, 'b' => 2];

        self::assertSame(['a' => 1, 'b' => 2], CacheSupport::getMany('local_example', ['a', 'b']));
    }

    #[Test]
    public function testGetManyReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::getMany('local_example', ['a']));
    }

    #[Test]
    public function testGetManyReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_get_many_throws'] = true;

        self::assertFalse(CacheSupport::getMany('local_example', ['a']));
    }

    #[Test]
    public function testSetManyStoresTheEntriesAndReturnsTrue(): void
    {
        self::assertTrue(CacheSupport::setMany('local_example', ['a' => 1, 'b' => 2]));
        self::assertSame(1, $GLOBALS['__middag_test_cache_store']['a']);
        self::assertSame(2, $GLOBALS['__middag_test_cache_store']['b']);
    }

    #[Test]
    public function testSetManyReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::setMany('local_example', ['a' => 1]));
    }

    #[Test]
    public function testSetManyReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_set_many_throws'] = true;

        self::assertFalse(CacheSupport::setMany('local_example', ['a' => 1]));
    }

    #[Test]
    public function testSetManyReportsAPartialBackendFailure(): void
    {
        // set_many() returns the count actually stored; 1 of 2 must not
        // read as success.
        $GLOBALS['__middag_test_cache_set_many_result'] = 1;

        self::assertFalse(CacheSupport::setMany('local_example', ['a' => 1, 'b' => 2]));
    }

    #[Test]
    public function testPurgeClearsTheAreaAndReturnsTrue(): void
    {
        $GLOBALS['__middag_test_cache_store'] = ['a' => 1];

        self::assertTrue(CacheSupport::purge('local_example'));
        self::assertSame([], $GLOBALS['__middag_test_cache_store']);
    }

    #[Test]
    public function testPurgeReturnsFalseWhenTheCacheCannotBeMade(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        self::assertFalse(CacheSupport::purge('local_example'));
    }

    #[Test]
    public function testPurgeReturnsFalseWhenTheCacheThrows(): void
    {
        $GLOBALS['__middag_test_cache_purge_throws'] = true;

        self::assertFalse(CacheSupport::purge('local_example'));
    }

    private function resetCacheGlobals(): void
    {
        foreach ([
            '__middag_test_cache_store',
            '__middag_test_cache_get_many',
            '__middag_test_cache_set_result',
            '__middag_test_cache_delete_result',
            '__middag_test_cache_make_throws',
            '__middag_test_cache_get_throws',
            '__middag_test_cache_set_throws',
            '__middag_test_cache_has_throws',
            '__middag_test_cache_delete_throws',
            '__middag_test_cache_delete_many_throws',
            '__middag_test_cache_delete_many_result',
            '__middag_test_cache_get_many_throws',
            '__middag_test_cache_set_many_throws',
            '__middag_test_cache_set_many_result',
            '__middag_test_cache_purge_throws',
        ] as $key) {
            unset($GLOBALS[$key]);
        }

        $GLOBALS['__middag_test_cache_store'] = [];
    }

    private function transaction(bool $byHand = false): AfterCommitQueue
    {
        $GLOBALS['DB'] = $this->createStub(moodle_database::class);
        $GLOBALS['DB']->method('is_transaction_started')->willReturn($byHand);

        return AfterCommit::queue($GLOBALS['DB']);
    }
}
