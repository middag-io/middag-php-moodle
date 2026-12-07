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

use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The kernel boots only a container built with its own facade base as
 * `middag.facade_base` (MDL-026): a composition that left `facadeBase:` out
 * of MoodleBootstrap fails the boot instead of running without the
 * framework's slot check. A composition that names another plugin's base is
 * refused earlier, by that check at compile time.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelFacadeBaseBootTest extends KernelTestCase
{
    #[Test]
    public function aContainerBuiltWithoutTheFacadeBaseFailsTheBoot(): void
    {
        // MoodleBootstrap without facadeBase: sets no middag.facade_base, so
        // the framework's FacadeSwapPass checks no slot at compile time.
        FixtureComposition::$builders[PluginAKernel::class] = static function (RouterInterface $router): ContainerBuilder {
            $builder = FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder): void {
                $builder->getParameterBag()->remove(FacadeSwapPass::FACADE_BASE_PARAMETER);
            });
            $builder->set(RouterInterface::class, $router);

            return $builder;
        };

        try {
            PluginAKernel::container();
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            self::assertStringContainsString('was built without its facade base', (string) $kernelBootException->getPrevious()?->getMessage());
        }
    }

    #[Test]
    public function aContainerThatIsNotSymfonysFailsTheBootWithItsOwnMessage(): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static function (RouterInterface $router): ContainerInterface {
            $builder = FixtureComposition::compile('local_plugina');
            $builder->set(RouterInterface::class, $router);

            return new class($builder) implements ContainerInterface {
                public function __construct(private readonly ContainerInterface $inner) {}

                public function get(string $id): mixed
                {
                    return $this->inner->get($id);
                }

                public function has(string $id): bool
                {
                    return $this->inner->has($id);
                }
            };
        };

        try {
            PluginAKernel::container();
            self::fail('The boot must fail.');
        } catch (KernelBootException $kernelBootException) {
            self::assertStringContainsString('needs the Symfony container', (string) $kernelBootException->getPrevious()?->getMessage());
        }
    }

    #[Test]
    public function aContainerWithTheKernelsFacadeBaseBoots(): void
    {
        self::assertNotNull(PluginAKernel::container());
    }
}
