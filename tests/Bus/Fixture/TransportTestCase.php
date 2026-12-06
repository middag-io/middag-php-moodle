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

use core\task\adhoc_task;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\Messenger\Envelope;

/**
 * Base of the transport tests that need no kernel: the transport over the
 * in-memory adhoc table, with a logger that keeps its lines.
 *
 * @internal
 */
abstract class TransportTestCase extends TestCase
{
    protected LiveAdhocService $adhoc;

    /** @var list<array{level: string, message: string}> */
    protected array $log = [];

    protected function setUp(): void
    {
        LiveAdhocQueue::start();
        $this->adhoc = new LiveAdhocService();
        $this->log = [];
    }

    protected function tearDown(): void
    {
        LiveAdhocQueue::reset();
    }

    protected function transport(string $name = 'async'): MoodleAdhocTransport
    {
        $log = &$this->log;

        $logger = new class($log) extends AbstractLogger {
            /** @param list<array{level: string, message: string}> $log */
            public function __construct(private array &$log) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->log[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };

        return new MoodleAdhocTransport($this->adhoc, QueueTask::class, $name, logger: $logger);
    }

    /** Queue a command through the transport and return the task row. */
    protected function send(MoodleAdhocTransport $transport, Envelope $envelope): adhoc_task
    {
        $transport->send($envelope);
        $ids = LiveAdhocQueue::ids();

        return LiveAdhocQueue::$rows[(int) end($ids)];
    }
}
