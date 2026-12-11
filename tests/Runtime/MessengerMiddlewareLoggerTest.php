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

use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Logging\MinimumLevelLogger;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Symfony's send and handle middleware log every dispatch at INFO. On Moodle
 * they get a logger that forwards only WARNING and above to the container's
 * logger, so a dispatch never reaches `MoodleLogger` and its `debugging()`.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[CoversClass(MoodleHostEntryPass::class)]
final class MessengerMiddlewareLoggerTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingLogger::$records = [];
    }

    #[Test]
    public function theBootstrapRegistersAWarningThresholdOverTheContainerLogger(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->configure($builder);

        $definition = $builder->getDefinition(MoodleHostEntryPass::MESSENGER_MIDDLEWARE_LOGGER_ID);
        self::assertSame(MinimumLevelLogger::class, $definition->getClass());
        self::assertSame(LoggerInterface::class, (string) $definition->getArgument(0));
        self::assertSame('warning', $definition->getArgument(1));
    }

    #[Test]
    #[DataProvider('orders')]
    public function bothMiddlewareGetTheThresholdLogger(bool $configureFirst): void
    {
        $builder = $this->builder($configureFirst);
        (new MoodleHostEntryPass())->process($builder);

        foreach (['messenger.middleware.send_message', 'messenger.middleware.handle_message'] as $id) {
            $calls = array_values(array_filter($builder->getDefinition($id)->getMethodCalls(), static fn (array $call): bool => $call[0] === 'setLogger'));
            self::assertCount(1, $calls, $id);
            $argument = $calls[0][1][0];
            self::assertInstanceOf(Reference::class, $argument, $id);
            self::assertSame(MoodleHostEntryPass::MESSENGER_MIDDLEWARE_LOGGER_ID, (string) $argument, $id);
        }
    }

    #[Test]
    #[DataProvider('orders')]
    public function aDispatchLogsNothingThroughTheContainerLogger(bool $configureFirst): void
    {
        $builder = $this->builder($configureFirst);
        $builder->register(MiddlewareLoggerHandler::class, MiddlewareLoggerHandler::class)
            ->addTag('messenger.message_handler', ['handles' => MiddlewareLoggerMessage::class]);
        $builder->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->getAlias(MessageBusInterface::class)->setPublic(true);
            }
        }, PassConfig::TYPE_BEFORE_REMOVING);
        $builder->compile();

        $bus = $builder->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new MiddlewareLoggerMessage());

        self::assertSame(1, MiddlewareLoggerHandler::$handled, 'the message was handled');
        self::assertSame([], RecordingLogger::$records, 'no INFO line of the middleware reached the container logger');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function orders(): iterable
    {
        yield 'bindings first' => [true];

        yield 'messenger definitions first' => [false];
    }

    private function builder(bool $configureFirst): ContainerBuilder
    {
        MiddlewareLoggerHandler::$handled = 0;

        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        $facades = FrameworkDefaults::register($builder);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);

        $bootstrap = new MoodleBootstrap('local_example', 'local_example_failed');

        if ($configureFirst) {
            $bootstrap->configure($builder);
            MessengerDefinitions::register($builder);
            MessengerConfigurator::configure($builder, new MessengerOptions());
        } else {
            MessengerDefinitions::register($builder);
            MessengerConfigurator::configure($builder, new MessengerOptions());
            $bootstrap->configure($builder);
        }

        // The plugin's logger, recording instead of calling debugging().
        $builder->register(LoggerInterface::class, RecordingLogger::class);
        KernelPasses::register($builder, $facades);

        return $builder;
    }
}

/** @internal */
final class MiddlewareLoggerMessage extends stdClass {}

/** @internal */
final class MiddlewareLoggerHandler
{
    public static int $handled = 0;

    public function __invoke(MiddlewareLoggerMessage $message): void
    {
        ++self::$handled;
    }
}
