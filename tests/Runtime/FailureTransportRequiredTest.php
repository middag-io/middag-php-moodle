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

use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Serialization\Serializer;

/**
 * The failure transport is built from the DSN and the table name, registered as
 * `messenger.transport.failed` and resolved by the failure listener; an adhoc
 * transport without a failure table or a failure transport fails the compile.
 *
 * @internal
 */
#[CoversClass(MoodleFailureTransportFactory::class)]
#[CoversClass(MoodleHostEntryPass::class)]
#[RunTestsInSeparateProcesses]
final class FailureTransportRequiredTest extends QueueTestCase
{
    #[Test]
    public function theFactoryBuildsTheFailureTransport(): void
    {
        $factory = new MoodleFailureTransportFactory('local_producta_failed');

        self::assertTrue($factory->supports('moodle-failed://default', []));
        self::assertFalse($factory->supports('moodle-adhoc://async', []));

        $transport = $factory->createTransport('moodle-failed://default', ['transport_name' => 'failed'], new Serializer());

        self::assertInstanceOf(MoodleFailureTransport::class, $transport);
        self::assertInstanceOf(ListableReceiverInterface::class, $transport);

        $this->expectException(InvalidArgumentException::class);

        $factory->createTransport('moodle-failed://other', [], new Serializer());
    }

    #[Test]
    public function configureWiresTheFailureTransport(): void
    {
        $task = $this->dispatch(new QueuedCommand('doomed', QueuedCommand::UNRECOVERABLE));

        $task->execute();

        self::assertSame(['doomed'], QueuedCommandHandler::$handled);
        self::assertCount(1, $this->db->rows, 'the failure listener resolved the failure transport and wrote to the consumer table');
        self::assertSame(['local_producta_failed'], array_values(array_unique($this->db->tables)));
        self::assertSame([(int) $task->get_id()], LiveAdhocQueue::ids());
    }

    #[Test]
    public function anAdhocTransportWithoutAFailureTransportFailsTheCompile(): void
    {
        $exception = $this->bootFailure(['async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => QueueTask::class])]);

        self::assertStringContainsString('moodle-failed://default', $exception->getMessage());
        self::assertStringContainsString('async', $exception->getMessage());
    }

    #[Test]
    public function anAdhocTransportWithoutAFailureTableFailsTheCompile(): void
    {
        $container = $this->container('');

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail without a table name.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('no failure table name was passed', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    public function theMessageNamesTheTableAndTheXmldbSnippet(): void
    {
        try {
            (new MoodleHostEntryPass())->process($this->container('local_widgets_failed', withFailureTransport: false));
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            $message = $moodleConfigurationException->getMessage();

            self::assertStringContainsString('local_widgets_failed', $message, 'the table');
            self::assertStringContainsString('[async, mail]', $message, 'the transports');
            self::assertStringContainsString('<TABLE NAME="local_widgets_failed"', $message, 'the XMLDB snippet');
            self::assertStringContainsString('<FIELD NAME="timecreated"', $message);
            self::assertStringContainsString('db/install.xml', $message);
        }
    }

    #[Test]
    public function noAdhocTransportNeedsNoFailureTable(): void
    {
        QueueComposition::install(transports: ['sync' => new TransportOptions(dsn: 'sync://')]);

        self::assertInstanceOf(MessageBusInterface::class, ProductAKernel::get('messenger.bus.default'));

        $container = new ContainerBuilder();
        $container->setParameter('middag.moodle.failure_table', 'local_x_failed');
        $container->setDefinition('messenger.transport.sync', (new Definition(stdClass::class, ['sync://']))->addTag('messenger.receiver', ['alias' => 'sync']));
        (new MoodleHostEntryPass())->process($container);

        $this->addToAssertionCount(1);
    }

    private function container(string $table, bool $withFailureTransport = true): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('middag.moodle.failure_table', $table);

        foreach (['async', 'mail'] as $name) {
            $container->setDefinition('messenger.transport.' . $name, (new Definition(stdClass::class, ['moodle-adhoc://' . $name]))->addTag('messenger.receiver', ['alias' => $name]));
        }

        if ($withFailureTransport) {
            $container->setDefinition('messenger.transport.failed', (new Definition(stdClass::class, ['moodle-failed://default']))->addTag('messenger.receiver', ['alias' => 'failed']));
        }

        return $container;
    }

    /**
     * @param array<string, TransportOptions> $transports
     */
    private function bootFailure(array $transports): MoodleConfigurationException
    {
        QueueComposition::install(transports: $transports);

        try {
            ProductAKernel::get('messenger.bus.default');
        } catch (KernelBootException $kernelBootException) {
            $previous = $kernelBootException->getPrevious();
            self::assertInstanceOf(MoodleConfigurationException::class, $previous);

            return $previous;
        }

        self::fail('The boot must fail.');
    }
}
