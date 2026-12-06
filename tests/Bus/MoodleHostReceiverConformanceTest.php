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

use Middag\Framework\Bus\Conformance\HostReceiverConformanceTestCase;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocService;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * The receive side of the queue meets the framework's host receiver contract:
 * drain and exit, a delayed message is not yielded early, retry, failure
 * transport, ack and reject.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleHostReceiverConformanceTest extends HostReceiverConformanceTestCase
{
    /** @var list<string> */
    private array $log = [];

    private MoodleAdhocTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();

        LiveAdhocQueue::start();
        $this->log = [];

        $log = &$this->log;
        $logger = new class($log) extends AbstractLogger {
            /** @param list<string> $log */
            public function __construct(private array &$log) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->log[] = (string) $message;
            }
        };

        $this->transport = new MoodleAdhocTransport(new LiveAdhocService(), QueueTask::class, $this->transportName(), logger: $logger);
    }

    protected function tearDown(): void
    {
        LiveAdhocQueue::reset();
    }

    protected function createReceiver(): TransportInterface
    {
        return $this->transport;
    }

    protected function enqueue(Envelope $envelope, int $delayMs = 0): void
    {
        $this->transport->send($delayMs > 0 ? $envelope->with(new DelayStamp($delayMs)) : $envelope);
    }

    protected function pendingCount(): int
    {
        return \count(LiveAdhocQueue::ids());
    }

    protected function insertUndecodableRow(): void
    {
        $task = new QueueTask();
        $task->set_custom_data_as_string('not json');
        LiveAdhocQueue::queue($task);
    }

    protected function loggedMessages(): array
    {
        return $this->log;
    }
}
