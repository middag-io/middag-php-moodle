<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\MessengerTopology;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\MoodleAdhocTransportFactory;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Serialization\Serializer;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * The transport is a Symfony `TransportInterface` built from the DSN by its
 * factory, tagged as a receiver by the framework configurator and refuses what
 * it cannot carry with Messenger's own exceptions.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
#[CoversClass(MoodleAdhocTransportFactory::class)]
final class MoodleAdhocTransportTest extends TransportTestCase
{
    #[Test]
    public function isATransportBuiltFromTheDsn(): void
    {
        $factory = new MoodleAdhocTransportFactory($this->adhoc);
        $dsn = 'moodle-adhoc://async';
        $options = ['task' => QueueTask::class, 'transport_name' => 'async'];

        self::assertTrue($factory->supports($dsn, $options));
        self::assertFalse($factory->supports('doctrine://default', $options));

        $transport = $factory->createTransport($dsn, $options, new Serializer());

        self::assertInstanceOf(MoodleAdhocTransport::class, $transport);
        self::assertInstanceOf(TransportInterface::class, $transport);
    }

    #[Test]
    public function theConfiguratorTagsItAsReceiver(): void
    {
        $builder = new ContainerBuilder();
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(
            transports: [
                'async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => QueueTask::class]),
                'failed' => new TransportOptions(dsn: 'moodle-failed://default'),
            ],
            failureTransport: 'failed',
            routing: [QueuedCommand::class => ['async']],
        ));

        $definition = $builder->getDefinition('messenger.transport.async');

        self::assertSame('async', $definition->getTag('messenger.receiver')[0]['alias']);
        self::assertSame(['moodle-adhoc://async', ['task' => QueueTask::class, 'transport_name' => 'async']], array_slice($definition->getArguments(), 0, 2));

        // The framework's compile-time reader, never the build parameter it removes.
        $transports = [];
        foreach (MessengerTopology::fromContainer($builder) as $declaration) {
            $transports[$declaration->name] = $declaration;
        }

        self::assertSame('moodle-adhoc://async', $transports['async']->dsn);
        self::assertSame('failed', $transports['async']->failureTransport);
        self::assertSame([QueuedCommand::class => ['async']], $builder->getParameter(MessengerConfigurator::ROUTING_PARAMETER));
        self::assertSame('failed', $builder->getParameter(MessengerConfigurator::FAILURE_PARAMETER));
    }

    #[Test]
    public function refusesANonCommand(): void
    {
        $transport = $this->transport();

        try {
            $transport->send(new Envelope(new stdClass()));
            self::fail('A message that is not a command must be refused.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->adhoc->queued, 'no task is created for a refused message');
        }
    }

    #[Test]
    public function aFalseQueueThrowsTransportException(): void
    {
        $this->adhoc->accept = false;

        $this->expectException(TransportException::class);

        $this->transport()->send(new Envelope(new QueuedCommand()));
    }

    #[Test]
    public function aDsnHostThatDiffersFromTheTransportNameThrows(): void
    {
        $factory = new MoodleAdhocTransportFactory($this->adhoc);

        $this->expectException(InvalidArgumentException::class);

        $factory->createTransport('moodle-adhoc://other', ['task' => QueueTask::class, 'transport_name' => 'async'], new Serializer());
    }

    #[Test]
    public function theTaskOptionMustBeAMessengerTask(): void
    {
        $factory = new MoodleAdhocTransportFactory($this->adhoc);

        $this->expectException(InvalidArgumentException::class);

        $factory->createTransport('moodle-adhoc://async', ['task' => stdClass::class, 'transport_name' => 'async'], new Serializer());
    }

    #[Test]
    public function twoTransportsCannotShareATaskClass(): void
    {
        $factory = new MoodleAdhocTransportFactory($this->adhoc);
        $factory->createTransport('moodle-adhoc://async', ['task' => QueueTask::class, 'transport_name' => 'async'], new Serializer());
        $factory->createTransport('moodle-adhoc://async', ['task' => QueueTask::class, 'transport_name' => 'async'], new Serializer());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('share the task');

        $factory->createTransport('moodle-adhoc://slow', ['task' => QueueTask::class, 'transport_name' => 'slow'], new Serializer());
    }
}
