<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Bus\Contract\RecurringTurnStoreInterface;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAGreeterFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\SeenLibraryVersionNotice;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The composition root of a plugin with a queue: `async` over the Moodle adhoc
 * queue and `failed` over the consumer's failure table.
 *
 * It is what a plugin writes: the messenger configuration first, the framework
 * defaults, the Moodle bootstrap, the handler, the kernel passes last.
 *
 * @internal
 */
final class QueueComposition
{
    public const string COMPONENT = 'local_plugina';

    public const string TABLE = 'local_plugina_failed';

    /**
     * Install the composition for {@see PluginAKernel}.
     *
     * @param array<string, mixed>                  $retry           the retry strategy of `async`
     * @param null|callable(ContainerBuilder): void $extra           bindings before the kernel passes
     * @param bool                                  $recordingLogger whether the plugin binds a recording logger instead of the Moodle one
     * @param array<class-string, list<string>>     $routing         message class to transport names
     * @param null|array<string, TransportOptions>  $transports      replaces the default two transports
     */
    public static function install(array $retry = ['max_retries' => 2, 'delay' => 1000, 'multiplier' => 1, 'jitter' => 0.0], ?callable $extra = null, ?array $transports = null, ?string $failureTable = self::TABLE, bool $recordingLogger = true, array $routing = [QueuedCommand::class => ['async']]): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static function (RouterInterface $router) use ($retry, $extra, $transports, $failureTable, $recordingLogger, $routing): ContainerBuilder {
            $builder = new ContainerBuilder();
            $builder->register(RouterInterface::class)->setSynthetic(true);

            MessengerDefinitions::register($builder);
            MessengerConfigurator::configure($builder, new MessengerOptions(
                transports: $transports ?? [
                    'async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => QueueTask::class], retryStrategy: $retry),
                    MoodleFailureTransport::NAME => new TransportOptions(dsn: 'moodle-failed://default'),
                ],
                failureTransport: $failureTable === null || $transports !== null ? null : MoodleFailureTransport::NAME,
                routing: $transports === null ? $routing : [],
            ));
            WorkerServices::register($builder);

            // A plugin has its own facade base: the default slot hands it no HookFacade.
            $facades = FrameworkDefaults::register($builder, [PluginAGreeterFacade::class], false);
            $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
            (new MoodleBootstrap(self::COMPONENT, $failureTable, facadeBase: PluginAFacade::class))->configure($builder);
            $builder->register(LibraryVersionNoticeInterface::class, SeenLibraryVersionNotice::class);

            $builder->register(RecurringTurnStoreInterface::class, MemoryTurnStore::class);

            if ($recordingLogger) {
                $builder->register(LoggerInterface::class, RecordingLogger::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            }

            $builder->register(FixtureGreeter::class, FixtureGreeter::class)
                ->setArguments([self::COMPONENT])
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            $builder->register(QueuedCommandHandler::class, QueuedCommandHandler::class)->addTag('messenger.message_handler');
            $builder->register(RecurringPingHandler::class, RecurringPingHandler::class)->addTag('messenger.message_handler');
            $builder->register(RecurringPing::class, RecurringPing::class)->setAutoconfigured(true);
            $builder->register(NightlyReport::class, NightlyReport::class)->setAutoconfigured(true);

            if ($extra !== null) {
                $extra($builder);
            }

            KernelPasses::register($builder, [...$facades, PluginAGreeterFacade::class]);
            $builder->compile();
            $builder->set(RouterInterface::class, $router);

            return $builder;
        };
    }
}
