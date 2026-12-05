<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Moodle\Output\Contract\ViewAdapterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Services are private by default; facade accessors and ids tagged
 * `middag.host_entry` are public, through the framework's HostVisibilityPass.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class HostVisibilityTest extends TestCase
{
    protected function tearDown(): void
    {
        ProductAFacade::setFacadeContainer(null);
    }

    #[Test]
    public function everythingIsPrivateByDefault(): void
    {
        $container = FixtureComposition::compile('local_producta');

        self::assertFalse($container->has('fixture.private'));

        foreach ([ConfigResolverInterface::class, ConnectionAdapterInterface::class, ViewAdapterInterface::class] as $binding) {
            self::assertFalse($container->has($binding), $binding . ' must stay private');
        }
    }

    #[Test]
    public function accessorsAndHostEntriesArePublic(): void
    {
        $container = FixtureComposition::compile('local_producta');

        // FixtureGreeter is both a host entry and the accessor of a facade.
        self::assertTrue($container->has(FixtureGreeter::class));
        self::assertTrue($container->has(LoggerInterface::class));
        self::assertTrue($container->has('event_dispatcher'));
    }
}
