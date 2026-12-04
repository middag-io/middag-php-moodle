<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cache;

use Middag\Moodle\Cache\MoodleMucAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * TTL is per item: an expired entry is gone from doFetch and doHave.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleMucAdapterTtlTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_cache_store'] = [];
        $GLOBALS['__middag_test_cache_simple_keys'] = true;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws']);
    }

    #[Test]
    public function anExpiredEntryIsGoneFromFetchAndHave(): void
    {
        $clock = new MockClock('2026-01-01 00:00:00');
        $adapter = new MoodleMucAdapter('local_example', 'items', clock: $clock);

        $short = $adapter->getItem('short')->set('a')->expiresAfter(10);
        $long = $adapter->getItem('long')->set('b')->expiresAfter(100);
        $adapter->save($short);
        $adapter->save($long);

        self::assertTrue($adapter->hasItem('short'));
        self::assertTrue($adapter->getItem('short')->isHit());

        $clock->sleep(11);

        self::assertFalse($adapter->hasItem('short'));
        self::assertFalse($adapter->getItem('short')->isHit());
        self::assertTrue($adapter->hasItem('long'));
        self::assertSame('b', $adapter->getItem('long')->get());
    }

    #[Test]
    public function aLifetimeOfZeroNeverExpires(): void
    {
        $clock = new MockClock('2026-01-01 00:00:00');
        $adapter = new MoodleMucAdapter('local_example', 'items', clock: $clock);

        $adapter->save($adapter->getItem('forever')->set('v'));

        $clock->sleep(10 * 365 * 86400);

        self::assertTrue($adapter->hasItem('forever'));
    }

    #[Test]
    public function theDefaultLifetimeAppliesToItemsWithoutOne(): void
    {
        $clock = new MockClock('2026-01-01 00:00:00');
        $adapter = new MoodleMucAdapter('local_example', 'items', defaultLifetime: 5, clock: $clock);

        $adapter->save($adapter->getItem('k')->set('v'));

        $clock->sleep(6);

        self::assertFalse($adapter->hasItem('k'));
    }
}
