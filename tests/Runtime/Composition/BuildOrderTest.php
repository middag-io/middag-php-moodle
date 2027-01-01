<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use LogicException;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Facade\FacadeSwapRegistry;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The build order of the root: a Moodle binding replaces a default by id, when
 * the framework defaults came first; `KernelPasses::register()` last
 * before the compile, with every facade class the root collected.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class BuildOrderTest extends TestCase
{
    #[Test]
    public function aMoodleBindingAfterTheDefaultsReplacesTheDefault(): void
    {
        $builder = new ContainerBuilder();
        FrameworkDefaults::register($builder);
        $default = $builder->findDefinition(MailerInterface::class)->getArguments();

        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);

        self::assertNotSame($default, $builder->findDefinition(MailerInterface::class)->getArguments());
        // The mailer goes through the contract, so the rules of the framework around it hold.
        self::assertSame(TransportInterface::class, (string) $builder->findDefinition(MailerInterface::class)->getArgument(0));
        self::assertSame(MoodleMailTransport::class, $builder->findDefinition(TransportInterface::class)->getClass());
    }

    #[Test]
    public function kernelPassesLastMakesEveryCollectedFacadeAnAccessor(): void
    {
        $registry = $this->registry(FixtureComposition::compile('local_plugina'));

        $registry->swap(FixtureGreeter::class, new FixtureGreeter('swapped'));

        self::assertSame('swapped', $registry->resolve(FixtureGreeter::class, static fn (): FixtureGreeter => new FixtureGreeter())->greet());
    }

    #[Test]
    public function aFacadeCollectedAfterKernelPassesIsNoAccessor(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $facades = FrameworkDefaults::register($builder);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_example', 'local_example_failed'))->configure($builder);
        $builder->register(FixtureGreeter::class, FixtureGreeter::class);

        // The greeter facade is not in the list the passes receive: a facade
        // the root collects after this call never becomes an accessor.
        KernelPasses::register($builder, $facades);
        $builder->compile();

        $this->expectException(LogicException::class);
        $this->registry($builder)->swap(FixtureGreeter::class, new FixtureGreeter('swapped'));
    }

    private function registry(ContainerBuilder $builder): FacadeSwapRegistry
    {
        $registry = $builder->get(FacadeSwapPass::REGISTRY_ID);
        self::assertInstanceOf(FacadeSwapRegistry::class, $registry);

        return $registry;
    }
}
