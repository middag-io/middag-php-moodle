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

use LogicException;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Bus\Fixture\ExternalDurableFailureTransportFactory;
use Middag\Moodle\Tests\Bus\Fixture\FailureTopology;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Bus\Fixture\VolatileFailureTransportFactory;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Serialization\Serializer;

/**
 * The failure transport is built from the DSN and the table name, registered as
 * `messenger.transport.failed` and resolved by the failure listener. Each adhoc
 * transport needs a durable failure transport: the table one, or another whose
 * factory implements the framework's durable contract; a failure transport that
 * is not durable, or the table one without a table name, fails the compile. A
 * plugin without an adhoc transport needs no table.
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
        $factory = new MoodleFailureTransportFactory('local_plugina_failed');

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
        self::assertSame(['local_plugina_failed'], array_values(array_unique($this->db->tables)));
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
    public function aFailureTransportOverTheTableWithoutATableNameFailsTheCompile(): void
    {
        $container = FailureTopology::builder(
            ['async' => FailureTopology::adhoc('async'), 'failed' => new TransportOptions(dsn: 'moodle-failed://default')],
            'failed',
            null,
        );

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail without a table name.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('no failure table name was passed', $moodleConfigurationException->getMessage());
            self::assertStringContainsString('"failed"', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    public function theMessageNamesTheTableAndTheXmldbSnippet(): void
    {
        $container = FailureTopology::builder(['async' => FailureTopology::adhoc('async'), 'mail' => FailureTopology::adhoc('mail')], null, 'local_widgets_failed');

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            $message = $moodleConfigurationException->getMessage();

            self::assertStringContainsString('local_widgets_failed', $message, 'the table');
            self::assertStringContainsString('[async, mail]', $message, 'the transports');
            self::assertStringContainsString('"async" has no failure transport', $message);
            self::assertStringContainsString('<TABLE NAME="local_widgets_failed"', $message, 'the XMLDB snippet');
            self::assertStringContainsString('<FIELD NAME="timecreated"', $message);
            self::assertStringContainsString('db/install.xml', $message);
            self::assertStringContainsString('DurableFailureTransportFactoryInterface', $message, 'the other way out');
        }
    }

    #[Test]
    public function noAdhocTransportNeedsNoFailureTable(): void
    {
        QueueComposition::install(transports: ['sync' => new TransportOptions(dsn: 'sync://')], failureTable: null);

        self::assertInstanceOf(MessageBusInterface::class, PluginAKernel::get('messenger.bus.default'));
        self::assertFalse(PluginAKernel::container()->has('messenger.transport.failed'));
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function anAdhocTransportWithAnExternalDurableFailureTransportCompiles(): void
    {
        $container = FailureTopology::builder(
            ['async' => FailureTopology::adhoc('async'), 'failed' => new TransportOptions(dsn: ExternalDurableFailureTransportFactory::SCHEME . 'default')],
            'failed',
            null,
        );

        (new MoodleHostEntryPass())->process($container);
    }

    #[Test]
    public function aPluginWithAnExternalDurableFailureTransportBootsWithoutATable(): void
    {
        QueueComposition::install(
            extra: static function (ContainerBuilder $builder): void {
                $builder->register(ExternalDurableFailureTransportFactory::class, ExternalDurableFailureTransportFactory::class)
                    ->addTag('messenger.transport_factory');
            },
            transports: [
                'async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => QueueTask::class], failureTransport: 'failed'),
                'failed' => new TransportOptions(dsn: ExternalDurableFailureTransportFactory::SCHEME . 'default', failureTransport: 'failed'),
            ],
            failureTable: null,
        );

        self::assertInstanceOf(MessageBusInterface::class, PluginAKernel::get('messenger.bus.default'));
    }

    #[Test]
    #[DataProvider('notDurableFailureDsns')]
    public function aFailureTransportThatIsNotDurableFailsTheCompile(string $dsn): void
    {
        $container = FailureTopology::builder(['async' => FailureTopology::adhoc('async'), 'failed' => new TransportOptions(dsn: $dsn)], 'failed', 'local_widgets_failed');

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('the failure transport "failed" of "async" is ' . substr($dsn, 0, (int) strpos($dsn, '://') + 3) . ', which is not durable', $moodleConfigurationException->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDurableFailureDsns(): iterable
    {
        yield 'synchronous' => ['sync://'];

        yield 'in memory' => ['in-memory://'];

        yield 'a factory outside the contract' => [VolatileFailureTransportFactory::SCHEME . 'default'];
    }

    #[Test]
    public function eachAdhocTransportNeedsItsOwnDurableFailureTransport(): void
    {
        $container = FailureTopology::builder(
            [
                'async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => QueueTask::class], failureTransport: 'failed'),
                'mail' => new TransportOptions(dsn: 'moodle-adhoc://mail', options: ['task' => QueueTask::class], failureTransport: 'lost'),
                'failed' => new TransportOptions(dsn: 'moodle-failed://default'),
                'lost' => new TransportOptions(dsn: 'in-memory://'),
            ],
            null,
            'local_widgets_failed',
        );

        try {
            (new MoodleHostEntryPass())->process($container);
            self::fail('The compile must fail: a moodle-failed:// transport elsewhere does not cover "mail".');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('the failure transport "lost" of "mail" is in-memory://', $moodleConfigurationException->getMessage());
            self::assertStringNotContainsString('of "async"', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function theTableTransportStillCompilesAsBefore(): void
    {
        $container = FailureTopology::builder(['async' => FailureTopology::adhoc('async'), 'failed' => new TransportOptions(dsn: 'moodle-failed://default')], 'failed', 'local_widgets_failed');

        (new MoodleHostEntryPass())->process($container);
    }

    #[Test]
    public function anEmptyTableNameIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pass null');

        new MoodleBootstrap('local_widgets', '');
    }

    #[Test]
    public function withoutATableTheTableFactoryIsNotRegistered(): void
    {
        $builder = new ContainerBuilder();
        (new MoodleBootstrap('local_widgets'))->configure($builder);

        self::assertFalse($builder->hasDefinition(MoodleFailureTransportFactory::class));
        self::assertNull((new MoodleBootstrap('local_widgets'))->failureTable());
    }

    /**
     * @param array<string, TransportOptions> $transports
     */
    private function bootFailure(array $transports): MoodleConfigurationException
    {
        QueueComposition::install(transports: $transports);

        try {
            PluginAKernel::get('messenger.bus.default');
        } catch (KernelBootException $kernelBootException) {
            $previous = $kernelBootException->getPrevious();
            self::assertInstanceOf(MoodleConfigurationException::class, $previous);

            return $previous;
        }

        self::fail('The boot must fail.');
    }
}
