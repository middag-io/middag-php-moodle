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
    #[Test]
    public function anEmptyNamespacePurgesTheArea(): void
    {
        $area = new FakeMucArea();
        $adapter = new MoodleMucAdapter('local_example', 'items', areaFactory: $area->factory());
        $adapter->save($adapter->getItem('k')->set('v'));

        self::assertTrue($adapter->clear());

        self::assertSame(1, $area->purges);
        self::assertFalse($adapter->hasItem('k'));
    }

    #[Test]
    public function aNamespaceUsesVersioningAndLeavesAnotherNamespaceIntact(): void
    {
        $area = new FakeMucArea();
        $one = new MoodleMucAdapter('local_example', 'items', 'one', areaFactory: $area->factory());
        $two = new MoodleMucAdapter('local_example', 'items', 'two', areaFactory: $area->factory());
        $one->save($one->getItem('k')->set('1'));
        $two->save($two->getItem('k')->set('2'));

        self::assertTrue($one->clear());

        self::assertSame(0, $area->purges);
        self::assertFalse($one->hasItem('k'));
        self::assertTrue($two->hasItem('k'));
        self::assertSame('2', $two->getItem('k')->get());
    }
}
