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
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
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
use ReflectionProperty;
use stdClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Symfony's send and handle middleware log every dispatch at INFO, and the
 * worker logs each handled message and its stop at INFO. On Moodle their
 * logger is wrapped in a filter that forwards only WARNING and above to the
 * container's logger, so none of them reaches `MoodleLogger` and its
 * `debugging()`.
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
    #[DataProvider('orders')]
    public function bothMiddlewareGetTheThresholdLogger(bool $configureFirst): void
    {
        $builder = $this->builder($configureFirst);
        (new MoodleHostEntryPass())->process($builder);

        foreach (['messenger.middleware.send_message', 'messenger.middleware.handle_message'] as $id) {
            $calls = array_values(array_filter($builder->getDefinition($id)->getMethodCalls(), static fn (array $call): bool => $call[0] === 'setLogger'));
            self::assertCount(1, $calls, $id);
            $this->assertWrapsTheContainerLogger($calls[0][1][0], $id);
        }

        $this->assertWrapsTheContainerLogger($builder->getDefinition(WorkerServices::FACTORY_ID)->getArgument(4), WorkerServices::FACTORY_ID);

        // A second run wraps nothing twice.
        (new MoodleHostEntryPass())->process($builder);
        $this->assertWrapsTheContainerLogger($builder->getDefinition(WorkerServices::FACTORY_ID)->getArgument(4), WorkerServices::FACTORY_ID);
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

    #[Test]
    #[DataProvider('orders')]
    public function aWorkerRunLogsNothingThroughTheContainerLogger(bool $configureFirst): void
    {
        $builder = $this->builder($configureFirst);
        $builder->register(MiddlewareLoggerHandler::class, MiddlewareLoggerHandler::class)
            ->addTag('messenger.message_handler', ['handles' => MiddlewareLoggerMessage::class]);
        $builder->compile();

        $factory = $builder->get(WorkerServices::FACTORY_ID);
        self::assertInstanceOf(WorkerFactory::class, $factory);

        $transport = new InMemoryTransport();
        $transport->send(new Envelope(new MiddlewareLoggerMessage()));

        $factory->run(['memory' => $transport], new WorkerRunOptions(messageLimit: 1));

        self::assertSame(1, MiddlewareLoggerHandler::$handled, 'the worker handled the message');
        self::assertSame([], RecordingLogger::$records, 'neither "handled successfully" nor the worker stop reached the container logger');
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function orders(): iterable
    {
        yield 'bindings first' => [true];

        yield 'messenger definitions first' => [false];
    }

    #[Test]
    public function aWarningStillReachesTheContainerLogger(): void
    {
        $builder = $this->builder(true);
        $builder->compile();

        $factory = $builder->get(WorkerServices::FACTORY_ID);
        self::assertInstanceOf(WorkerFactory::class, $factory);
        $logger = (new ReflectionProperty(WorkerFactory::class, 'logger'))->getValue($factory);
        self::assertInstanceOf(MinimumLevelLogger::class, $logger);

        $logger->info('dropped');
        $logger->warning('kept');

        self::assertSame(['kept'], array_column(RecordingLogger::$records, 'message'));
    }

    private function assertWrapsTheContainerLogger(mixed $argument, string $id): void
    {
        self::assertInstanceOf(Definition::class, $argument, $id);
        self::assertSame(MinimumLevelLogger::class, $argument->getClass(), $id);
        $inner = $argument->getArgument(0);
        self::assertInstanceOf(Reference::class, $inner, $id);
        self::assertSame(LoggerInterface::class, (string) $inner, $id);
        self::assertSame('warning', $argument->getArgument(1), $id);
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
