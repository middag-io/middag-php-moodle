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

use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * No definition argument holds a `$CFG` value; `kernel.debug` is the one
 * build-time read and it comes from MoodleContainerCache::debug().
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleContainerCache::class)]
final class ContainerDumpHoldsNoConfigTest extends TestCase
{
    private mixed $saved = null;

    protected function setUp(): void
    {
        global $CFG;
        $this->saved = $CFG ?? null;
        $CFG = new stdClass();
        $CFG->wwwroot = 'https://cfg-marker.example';
        $CFG->dirroot = '/cfg-marker/dirroot';
        $CFG->dataroot = '/cfg-marker/dataroot';
        $CFG->localcachedir = '/cfg-marker/localcache';
        $CFG->debugdisplay = true;
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->saved;
    }

    #[Test]
    public function noDefinitionArgumentHoldsAConfigValue(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        $serialized = serialize(array_map(static fn (Definition $definition): array => $definition->getArguments(), $builder->getDefinitions()))
            . serialize($builder->getParameterBag()->all());

        self::assertStringNotContainsString('cfg-marker', $serialized);
    }

    #[Test]
    public function kernelDebugComesFromTheCache(): void
    {
        global $CFG;

        foreach ([true, false] as $debug) {
            $CFG->debugdisplay = $debug;
            $builder = new ContainerBuilder();
            $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class);
            (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

            self::assertSame(MoodleContainerCache::debug(), $builder->getParameter('kernel.debug'));
            self::assertSame($debug, $builder->getParameter('kernel.debug'));
        }
    }
}
