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

use Middag\Framework\Kernel\Conformance\BootstrapConformanceTestCase;
use Middag\Framework\Kernel\Contract\BootstrapInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The framework's bootstrap kit over `MoodleBootstrap`.
 *
 * The kit compiles the result with the framework passes, so the bootstrap it
 * receives adds the two pieces every Moodle composition root supplies before
 * `configure()`: the synthetic router and the product's capability map.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleBootstrapConformanceTest extends BootstrapConformanceTestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_component_dir'] = __DIR__;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_component_dir']);
    }

    protected function createBootstrap(): BootstrapInterface
    {
        return new readonly class(new MoodleBootstrap('local_example', 'local_example_failed')) implements BootstrapInterface {
            public function __construct(private MoodleBootstrap $bootstrap) {}

            public function configure(ContainerBuilder $builder): void
            {
                $builder->register(RouterInterface::class)->setSynthetic(true);
                $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
                $this->bootstrap->configure($builder);
            }

            public function platform(): string
            {
                return $this->bootstrap->platform();
            }

            public function getProjectRoot(): string
            {
                return $this->bootstrap->getProjectRoot();
            }

            public function getOptions(): array
            {
                return $this->bootstrap->getOptions();
            }
        };
    }
}
