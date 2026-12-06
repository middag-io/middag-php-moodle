<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Security;

use InvalidArgumentException;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The capability map is the product's: the library ships no entry.
 *
 * @internal
 */
#[CoversClass(MoodleCapabilityMap::class)]
final class MoodleCapabilityMapTest extends TestCase
{
    #[Test]
    public function anUnknownKeyIsNullAndNoDefaultEntriesExist(): void
    {
        $default = new MoodleCapabilityMap();

        self::assertSame([], $default->all());
        // Not even the keys an older default granted.
        foreach (['manage', 'moderate', 'view', 'orders.manage'] as $key) {
            self::assertNull($default->capabilityFor($key));
        }

        self::assertSame([], (new ReflectionMethod(MoodleCapabilityMap::class, '__construct'))->getParameters()[0]->getDefaultValue());

        $map = new MoodleCapabilityMap(['orders.manage' => 'local/shop:manageorders']);
        self::assertSame('local/shop:manageorders', $map->capabilityFor('orders.manage'));
        self::assertNull($map->capabilityFor('orders.view'));

        $this->expectException(InvalidArgumentException::class);
        new MoodleCapabilityMap(['orders.view' => '']);
    }
}
