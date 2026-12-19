<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A builder with the messenger topology recorded the way a plugin's
 * composition records it, and the transport factories a composition
 * registers, for a compile check to read before the compile.
 *
 * @internal
 */
final class FailureTopology
{
    /**
     * @param array<string, TransportOptions> $transports
     * @param null|string                     $table      the failure table passed to MoodleBootstrap; null for none
     */
    public static function builder(array $transports, ?string $failureTransport, ?string $table): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(transports: $transports, failureTransport: $failureTransport));
        $builder->setParameter('middag.moodle.failure_table', $table);

        if ($table !== null) {
            $builder->register(MoodleFailureTransportFactory::class, MoodleFailureTransportFactory::class)
                ->setArguments([$table])
                ->addTag('messenger.transport_factory');
        }

        $builder->register(ExternalDurableFailureTransportFactory::class, ExternalDurableFailureTransportFactory::class)
            ->addTag('messenger.transport_factory');
        $builder->register(VolatileFailureTransportFactory::class, VolatileFailureTransportFactory::class)
            ->addTag('messenger.transport_factory');

        return $builder;
    }

    public static function adhoc(string $name): TransportOptions
    {
        return new TransportOptions(dsn: 'moodle-adhoc://' . $name, options: ['task' => QueueTask::class]);
    }
}
