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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Base of the queue tests that boot a kernel: a product with `async` over an
 * in-memory adhoc table and `failed` over an in-memory failure table, Moodle's
 * clock at a fixed time, and a recording logger.
 *
 * @internal
 */
abstract class QueueTestCase extends KernelTestCase
{
    protected FakeFailureDb $db;

    protected function setUp(): void
    {
        parent::setUp();

        LiveAdhocQueue::start();
        QueuedCommandHandler::reset();
        RecordingLogger::$records = [];

        global $DB, $USER;
        $DB = new FakeFailureDb();
        $this->db = $DB;
        $USER = new stdClass();
        $USER->id = 0;

        QueueComposition::install();
    }

    protected function tearDown(): void
    {
        LiveAdhocQueue::reset();
        QueuedCommandHandler::reset();

        unset($GLOBALS['__middag_test_missing_users'], $GLOBALS['__middag_test_inactive_users']);

        parent::tearDown();
    }

    /**
     * Send a command through the product's bus; the transport queues the row.
     *
     * @param list<StampInterface> $stamps
     */
    protected function dispatch(QueuedCommand $command, array $stamps = []): QueueTask
    {
        $bus = ProductAKernel::get('messenger.bus.default');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $before = LiveAdhocQueue::ids();
        $bus->dispatch(new Envelope($command, $stamps));
        $new = array_values(array_diff(LiveAdhocQueue::ids(), $before));
        self::assertCount(1, $new);

        $task = LiveAdhocQueue::$rows[$new[0]];
        self::assertInstanceOf(QueueTask::class, $task);

        return $task;
    }

    /** A row written as the serializer encodes the envelope, with any user, as cron would find it. */
    protected function craft(Envelope $envelope, ?int $user = null, string $transport = 'async'): QueueTask
    {
        $task = new QueueTask();
        $task->set_custom_data((new CommandSerializer())->encode($envelope) + ['transport' => $transport]);
        $task->set_userid($user);
        LiveAdhocQueue::queue($task);

        return $task;
    }

    /** A row with custom data that is not an envelope. */
    protected function craftRaw(string $customData): QueueTask
    {
        $task = new QueueTask();
        $task->set_custom_data_as_string($customData);
        LiveAdhocQueue::queue($task);

        return $task;
    }

    /** The envelope a queued row holds. */
    protected function envelopeOf(QueueTask $task): Envelope
    {
        $data = json_decode((string) $task->get_custom_data_as_string(), true);

        return (new CommandSerializer())->decode(['body' => $data['body'], 'headers' => $data['headers']]);
    }

    /**
     * The messages the recording logger kept at a level.
     *
     * @return list<string>
     */
    protected function logged(string $level): array
    {
        return array_values(array_map(
            static fn (array $record): string => $record['message'],
            array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === $level),
        ));
    }

    /**
     * The lines the task base wrote at a level, apart from those Symfony's own
     * listeners write through the same logger.
     *
     * @return list<string>
     */
    protected function loggedByTheTask(string $level): array
    {
        return array_values(array_filter($this->logged($level), static fn (string $message): bool => str_contains($message, 'adhoc task')));
    }
}
