<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Contract;

use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Routing\MoodleRouter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The router contract matches the WordPress adapter's: a route is registered
 * through the interface, not only through the concrete router.
 *
 * @internal
 */
#[CoversNothing]
final class RouterInterfaceContractTest extends TestCase
{
    #[Test]
    public function routesAreRegisteredThroughTheInterface(): void
    {
        self::assertTrue(method_exists(RouterInterface::class, 'register'));

        $contract = new ReflectionMethod(RouterInterface::class, 'register');
        $concrete = new ReflectionMethod(MoodleRouter::class, 'register');

        self::assertSame(
            array_map(static fn (ReflectionParameter $p): string => $p->getName(), $concrete->getParameters()),
            array_map(static fn (ReflectionParameter $p): string => $p->getName(), $contract->getParameters()),
        );
    }
}
