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

use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * The capability map is the consumer's: `configure()` accepts a builder
 * without it, and the compile fails naming the checker and the map.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleCapabilityMapWiringTest extends TestCase
{
    #[Test]
    public function aBuildWithoutTheMapFailsAndNamesTheCheckerAndTheMap(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $facades = FrameworkDefaults::register($builder);

        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        KernelPasses::register($builder, $facades);

        try {
            $builder->compile();
            self::fail('A build without the capability map must fail.');
        } catch (ServiceNotFoundException $serviceNotFoundException) {
            self::assertStringContainsString(MoodleCapabilityMap::class, $serviceNotFoundException->getMessage());
            self::assertStringContainsString('CapabilityChecker', $serviceNotFoundException->getMessage());
        }
    }

    #[Test]
    public function theConsumersMapReachesTheChecker(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);

        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        $checker = $builder->findDefinition(CapabilityCheckerInterface::class);
        self::assertSame(MoodleCapabilityChecker::class, $checker->getClass());
        self::assertSame(MoodleCapabilityMap::class, (string) $checker->getArgument(0));
    }
}
