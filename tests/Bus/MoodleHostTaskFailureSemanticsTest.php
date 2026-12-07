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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Conformance\ConformanceCommand;
use Middag\Framework\Bus\Conformance\ConformanceCommandHandler;
use Middag\Framework\Bus\Conformance\HostTaskFailureSemanticsConformanceTestCase;
use Middag\Framework\Bus\MessageBusFactory;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Bus\Fixture\FailableInMemoryTransport;
use Middag\Moodle\Tests\Bus\Fixture\FailingBootTask;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocService;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAFacade;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use Middag\Moodle\Tests\Runtime\Fixture\SeenLibraryVersionNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Stringable;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\EventListener\AddErrorDetailsStampListener;
use Symfony\Component\Messenger\EventListener\SendFailedMessageForRetryListener;
use Symfony\Component\Messenger\EventListener\SendFailedMessageToFailureTransportListener;
use Symfony\Component\Messenger\Handler\HandlerDescriptor;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The failure semantics of a host task, proven by the framework's conformance
 * case against the Moodle task base over the in-memory adhoc table: the
 * outcomes, the plumbing failures that rethrow and the boot failure.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
final class MoodleHostTaskFailureSemanticsTest extends HostTaskFailureSemanticsConformanceTestCase
{
    private const string TRANSPORT = 'async';

    private LiveAdhocService $adhoc;

    private FailableInMemoryTransport $failure;

    private MultiplierRetryStrategy $strategy;

    private bool $settled = false;

    /** @var list<string> */
    private array $critical = [];

    private string $errorLog;

    private int $originalId = 0;

    private bool $refuseWrites = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('PHPUNIT_TEST')) {
            \define('PHPUNIT_TEST', true);
        }

        global $CFG, $USER;
        $CFG ??= new stdClass();
        $CFG->wwwroot = 'https://moodle.example';
        $USER = new stdClass();
        $USER->id = 0;

        FixtureComposition::reset();
        PluginAKernel::resetAll();
        PluginBKernel::resetAll();
        LiveAdhocQueue::start();

        $this->adhoc = new LiveAdhocService();
        $this->failure = new FailableInMemoryTransport();
        $this->strategy = new MultiplierRetryStrategy(3, 600_000, 1, 0, 0.0);
        $this->settled = false;
        $this->critical = [];
        $this->originalId = 0;
        $this->refuseWrites = false;

        $this->errorLog = tempnam(sys_get_temp_dir(), 'mdl-errlog-') ?: '';
        ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        PluginAKernel::resetAll();
        PluginBKernel::resetAll();
        FixtureComposition::reset();
        LiveAdhocQueue::reset();
        @unlink($this->errorLog);
    }

    protected function runTask(Envelope $envelope): void
    {
        $serializer = new CommandSerializer();
        $transport = new MoodleAdhocTransport($this->adhoc, QueueTask::class, self::TRANSPORT, $serializer);

        $logger = new class($this->critical) extends AbstractLogger {
            /** @param list<string> $critical */
            public function __construct(private array &$critical) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'critical') {
                    $this->critical[] = (string) $message;
                }
            }
        };

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new AddErrorDetailsStampListener());
        $dispatcher->addSubscriber(new SendFailedMessageForRetryListener(
            new ServiceLocator([self::TRANSPORT => fn (): MoodleAdhocTransport => $transport]),
            new ServiceLocator([self::TRANSPORT => fn (): MultiplierRetryStrategy => $this->strategy]),
            $logger,
        ));
        $dispatcher->addSubscriber(new SendFailedMessageToFailureTransportListener(
            new ServiceLocator([self::TRANSPORT => fn (): InMemoryTransport => $this->failure]),
            $logger,
            [self::TRANSPORT => 'failed'],
        ));
        // The Worker acks or rejects the original inside handleMessage(), before this event.
        $dispatcher->addListener(WorkerRunningEvent::class, function (WorkerRunningEvent $event): void {
            $this->settled = $this->settled || !$event->isWorkerIdle();
        });

        $bus = (new MessageBusFactory())->create(
            new HandlersLocator([ConformanceCommand::class => [new HandlerDescriptor(new ConformanceCommandHandler())]]),
            null,
            $dispatcher,
        );

        $container = new Container();
        $container->set(WorkerServices::FACTORY_ID, new WorkerFactory($dispatcher, $bus, null, null, $logger));
        $container->set(CommandSerializer::class, $serializer);
        $container->set(LoggerInterface::class, $logger);
        $container->set(LibraryVersionGuard::class, new LibraryVersionGuard($logger, new SeenLibraryVersionNotice()));
        $container->setParameter(FacadeSwapPass::FACADE_BASE_PARAMETER, PluginAFacade::class);

        FixtureComposition::$builders[PluginAKernel::class] = static fn (): Container => $container;

        $task = new QueueTask();
        $task->set_custom_data($serializer->encode($envelope) + ['transport' => self::TRANSPORT]);

        $this->originalId = (int) LiveAdhocQueue::queue($task);

        LiveAdhocQueue::$refuse = $this->refuseWrites;
        $task->execute();
    }

    protected function runTaskWithFailingBoot(Envelope $envelope): void
    {
        FixtureComposition::$builders[PluginBKernel::class] = static function (): never {
            throw new RuntimeException('the container cannot be built');
        };

        $task = new FailingBootTask();
        $task->set_custom_data((new CommandSerializer())->encode($envelope) + ['transport' => self::TRANSPORT]);
        $task->set_id(99);
        $task->execute();
    }

    protected function hostQueue(): array
    {
        $serializer = new CommandSerializer();
        $queued = [];

        foreach (LiveAdhocQueue::$rows as $id => $task) {
            if ($id === $this->originalId) {
                continue;
            }

            $data = json_decode((string) $task->get_custom_data_as_string(), true);
            $queued[] = $serializer->decode(['body' => $data['body'], 'headers' => $data['headers']]);
        }

        return $queued;
    }

    protected function failureTransport(): FailableInMemoryTransport
    {
        return $this->failure;
    }

    protected function retryStrategy(): RetryStrategyInterface
    {
        return $this->strategy;
    }

    protected function failQueueWrites(): void
    {
        $this->refuseWrites = true;
        $this->failure->failSends = true;
    }

    protected function originalWasSettled(): bool
    {
        return $this->settled;
    }

    protected function criticalLog(): array
    {
        $lines = array_filter(explode("\n", (string) file_get_contents($this->errorLog)), static fn (string $line): bool => str_contains($line, '[middag.critical]'));

        return array_values([...$lines, ...array_filter($this->critical, static fn (string $line): bool => str_contains($line, 'adhoc task'))]);
    }
}
