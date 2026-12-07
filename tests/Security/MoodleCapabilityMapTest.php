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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The capability map is the plugin's: the library ships no entry, and it is a
 * bijection from domain keys onto plugin capabilities.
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

    #[Test]
    public function twoKeysForOneCapabilityAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"orders.manage" and "orders.edit" both map to "local/shop:manageorders"');

        new MoodleCapabilityMap(['orders.manage' => 'local/shop:manageorders', 'orders.edit' => 'local/shop:manageorders']);
    }

    #[Test]
    public function aCoreCapabilityIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('core capability "moodle/site:config"');

        new MoodleCapabilityMap(['orders.manage' => 'local/shop:manageorders', 'site.admin' => 'moodle/site:config']);
    }

    #[Test]
    #[DataProvider('notCapabilityNames')]
    public function aNameThatIsNotACapabilityIsRefused(string $capability): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a Moodle capability name');

        new MoodleCapabilityMap(['orders.manage' => $capability]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCapabilityNames(): iterable
    {
        yield 'no colon' => ['local/shop'];

        yield 'no plugin' => ['local:manage'];

        yield 'the component form' => ['local_shop:manage'];

        yield 'upper case' => ['local/Shop:manage'];

        yield 'trailing newline' => ["local/shop:manage\n"];

        yield 'spaces' => ['local/shop: manage'];
    }

    #[Test]
    public function distinctPluginCapabilitiesAreAccepted(): void
    {
        $map = new MoodleCapabilityMap(['orders.manage' => 'local/shop:manageorders', 'orders.view' => 'local/shop:vieworders', 'grades.view' => 'mod/quiz2:viewgrades']);

        self::assertCount(3, $map->all());
    }
}
