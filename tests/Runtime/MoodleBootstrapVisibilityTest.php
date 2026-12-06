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

use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The bootstrap's bindings are private; the logger keeps the host entry tag.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleBootstrapVisibilityTest extends TestCase
{
    #[Test]
    public function everyBindingIsPrivate(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        foreach ($builder->getDefinitions() as $id => $definition) {
            if ($id === 'service_container') {
                continue;
            }

            self::assertFalse($definition->isPublic(), $id . ' is public');
        }

        foreach ($builder->getAliases() as $id => $alias) {
            self::assertFalse($alias->isPublic(), $id . ' is public');
        }
    }

    #[Test]
    public function theLoggerKeepsTheHostEntryTag(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertTrue($builder->getDefinition(LoggerInterface::class)->hasTag(HostVisibilityPass::HOST_ENTRY_TAG));
    }
}
