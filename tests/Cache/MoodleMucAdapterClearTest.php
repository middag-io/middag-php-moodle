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
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws']);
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
}
