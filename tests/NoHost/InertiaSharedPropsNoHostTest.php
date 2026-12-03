<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\NoHost;

use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Runtime\Kernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A consumer that uses only the OSS libraries binds no navigation registry
 * (none of them ships one): the navigation prop is then an empty tree, not an
 * error.
 *
 * @internal
 */
#[CoversClass(InertiaSharedProps::class)]
final class InertiaSharedPropsNoHostTest extends TestCase
{
    protected function setUp(): void
    {
        Kernel::shutdown();

        // A booted kernel whose container holds no NavigationRegistryInterface.
        $reflection = new ReflectionClass(Kernel::class);
        $kernel = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('booted')->setValue($kernel, true);
        $reflection->getProperty('container')->setValue($kernel, new ContainerBuilder());
        $reflection->getProperty('instance')->setValue(null, $kernel);
    }

    protected function tearDown(): void
    {
        Kernel::shutdown();
    }

    public function testNavigationIsAnEmptyTreeWithoutARegistry(): void
    {
        $tree = InertiaSharedProps::buildNavigation();

        self::assertSame(['tree' => [], 'activeKey' => '', 'footer' => []], $tree->jsonSerialize());
    }
}
