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

use LogicException;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Runtime\MoodleBootstrap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * MDL-027 item 32: the failure table is optional. Without it no factory of
 * `moodle-failed://` is registered; an empty name is refused.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleBootstrapFailureTableTest extends TestCase
{
    #[Test]
    public function anEmptyTableNameIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pass null for a plugin without a failure table');

        new MoodleBootstrap('local_widgets', '');
    }

    #[Test]
    public function withoutATableNoTableFactoryIsRegistered(): void
    {
        $bootstrap = new MoodleBootstrap('local_widgets');
        $builder = new ContainerBuilder();
        $bootstrap->configure($builder);

        self::assertNull($bootstrap->failureTable());
        self::assertNull($bootstrap->getOptions()['failure_table']);
        self::assertFalse($builder->hasDefinition(MoodleFailureTransportFactory::class));
    }

    #[Test]
    public function withATableTheTableFactoryIsRegistered(): void
    {
        $bootstrap = new MoodleBootstrap('local_widgets', 'local_widgets_failed');
        $builder = new ContainerBuilder();
        $bootstrap->configure($builder);

        self::assertSame('local_widgets_failed', $bootstrap->failureTable());
        self::assertTrue($builder->getDefinition(MoodleFailureTransportFactory::class)->hasTag('messenger.transport_factory'));
    }
}
