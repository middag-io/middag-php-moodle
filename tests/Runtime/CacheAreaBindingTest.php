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

use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * configure() binds no cache adapter: the adapter needs the plugin's own
 * component and MUC area, so the consumer root defines `cache.app`.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class CacheAreaBindingTest extends TestCase
{
    #[Test]
    public function configureBindsNoCacheAdapter(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertFalse($builder->has('cache.app'));
        self::assertFalse($builder->has(CacheItemPoolInterface::class));

        foreach ($builder->getDefinitions() as $definition) {
            self::assertNotSame(MoodleMucAdapter::class, $definition->getClass());
        }
    }

    #[Test]
    public function theRootDefinesCacheAppWithComponentAndArea(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        // The consumer root, after the bootstrap configuration.
        $builder->register('cache.app', MoodleMucAdapter::class)->setArguments(['local_example', 'app']);

        $definition = $builder->getDefinition('cache.app');
        self::assertSame(MoodleMucAdapter::class, $definition->getClass());
        self::assertSame(['local_example', 'app'], $definition->getArguments());
    }
}
