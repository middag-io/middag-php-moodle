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

/**
 * Ids with any character map to valid MUC keys on a simpleKeys area.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleMucAdapterKeysTest extends TestCase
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
    public function everyStoredKeyIsLowerHexEvenForIdsWithSeparators(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items', 'ns');

        foreach (['a.b', 'a_b', 'a-b', 'a+b', str_repeat('x', 300)] as $id) {
            $adapter->save($adapter->getItem($id)->set($id));
        }

        self::assertNotSame([], $GLOBALS['__middag_test_cache_store']);

        foreach (array_keys($GLOBALS['__middag_test_cache_store']) as $key) {
            self::assertMatchesRegularExpression('/^[a-f0-9]+$/', (string) $key);
        }

        self::assertSame('a.b', $adapter->getItem('a.b')->get());
        self::assertSame('a_b', $adapter->getItem('a_b')->get());
    }

    #[Test]
    public function distinctIdsDoNotCollide(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');

        $adapter->save($adapter->getItem('a.b')->set(1));
        $adapter->save($adapter->getItem('a_b')->set(2));

        self::assertSame(1, $adapter->getItem('a.b')->get());
        self::assertSame(2, $adapter->getItem('a_b')->get());
    }
}
