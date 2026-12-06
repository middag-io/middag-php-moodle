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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\RecurringCommandPass;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Container\MoodleCheckingPass;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\Compiler\ResolveInstanceofConditionalsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Scheduler\DependencyInjection\AddScheduleMessengerPass;

/**
 * The two compiler passes `configure()` adds: the tagging pass at 50, after
 * autoconfiguration, and the checking pass at 5, after the framework's
 * recurring command pass and every module pass that tags between 11 and 49.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleHostEntryPass::class)]
#[CoversClass(MoodleCheckingPass::class)]
final class MoodleBootstrapCompilerPassTest extends TestCase
{
    #[Test]
    public function theTaggingPassRunsAt50(): void
    {
        self::assertSame(50, MoodleHostEntryPass::PRIORITY);

        $order = $this->passOrder($this->builder());

        self::assertLessThan($this->position($order, MoodleHostEntryPass::class), $this->position($order, ResolveInstanceofConditionalsPass::class), 'Autoconfiguration (100) runs first.');
        self::assertLessThan($this->position($order, RecurringCommandPass::class), $this->position($order, MoodleHostEntryPass::class));
    }

    #[Test]
    public function theCheckingPassRunsAt5AfterAModulePass(): void
    {
        self::assertSame(5, MoodleCheckingPass::PRIORITY);
        $command = RecurringFixture::command("cron: '@hourly'");

        $builder = $this->builder();
        $builder->register($command, $command);
        // A module pass tags the recurring command at 20, inside the tagging range.
        $builder->addCompilerPass(new readonly class($command) implements CompilerPassInterface {
            public function __construct(private string $command) {}

            public function process(ContainerBuilder $container): void
            {
                $container->getDefinition($this->command)->addResourceTag(RecurringCommandPass::TAG, ['cron' => '@hourly']);
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);

        $order = $this->passOrder($builder);
        self::assertLessThan($this->position($order, MoodleCheckingPass::class), $this->position($order, RecurringCommandPass::class));
        self::assertLessThan($this->position($order, AddScheduleMessengerPass::class), $this->position($order, MoodleCheckingPass::class));

        $this->expectException(MoodleConfigurationException::class);
        $this->expectExceptionMessage('@hourly');

        $builder->compile();
    }

    #[Test]
    public function itTagsTheCommandSerializer(): void
    {
        $builder = $this->builder();
        $builder->compile();

        self::assertTrue($builder->getDefinition(CommandSerializer::class)->hasTag(HostVisibilityPass::HOST_ENTRY_TAG));
        self::assertTrue($builder->getDefinition(CommandSerializer::class)->isPublic());
    }

    #[Test]
    public function theStepOrderDoesNotMatter(): void
    {
        $configureFirst = $this->builder(configureFirst: true);
        $messengerFirst = $this->builder(configureFirst: false);
        $configureFirst->compile();
        $messengerFirst->compile();

        foreach ([$configureFirst, $messengerFirst] as $builder) {
            self::assertTrue($builder->getDefinition(CommandSerializer::class)->hasTag(HostVisibilityPass::HOST_ENTRY_TAG));
        }

        self::assertSame(
            array_keys($configureFirst->findTaggedServiceIds(HostVisibilityPass::HOST_ENTRY_TAG)),
            array_keys($messengerFirst->findTaggedServiceIds(HostVisibilityPass::HOST_ENTRY_TAG)),
        );
    }

    /**
     * A composition root before its compile; step 2 (the Moodle bindings)
     * and step 3 (the messenger definitions) in either order.
     */
    private function builder(bool $configureFirst = true): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $facades = FrameworkDefaults::register($builder);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);

        $bootstrap = new MoodleBootstrap('local_example', 'local_example_failed');

        if ($configureFirst) {
            $bootstrap->configure($builder);
            MessengerDefinitions::register($builder);
        } else {
            MessengerDefinitions::register($builder);
            $bootstrap->configure($builder);
        }

        KernelPasses::register($builder, $facades);

        return $builder;
    }

    /**
     * @return list<class-string>
     */
    private function passOrder(ContainerBuilder $builder): array
    {
        return array_map(static fn (CompilerPassInterface $pass): string => $pass::class, $builder->getCompilerPassConfig()->getBeforeOptimizationPasses());
    }

    /**
     * @param list<class-string> $order
     */
    private function position(array $order, string $class): int
    {
        $position = array_search($class, $order, true);
        self::assertIsInt($position, $class . ' is not registered.');

        return $position;
    }
}
