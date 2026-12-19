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

use Middag\Framework\Bus\Conformance\DurableFailureTransportConformanceTestCase;
use Middag\Framework\Bus\Transport\DurableFailureTransportFactoryInterface;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Tests\Bus\Fixture\FakeFailureDb;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * The framework's durable failure transport kit over the consumer's failure
 * table: a new transport over the same `$DB` is another process.
 *
 * @internal
 */
#[CoversClass(MoodleFailureTransport::class)]
#[CoversClass(MoodleFailureTransportFactory::class)]
final class MoodleFailureTransportConformanceTest extends DurableFailureTransportConformanceTestCase
{
    private const string TABLE = 'local_example_failed';

    protected function setUp(): void
    {
        LiveAdhocQueue::start();
        LiveAdhocQueue::$now = 1_700_000_000;
    }

    protected function tearDown(): void
    {
        LiveAdhocQueue::reset();
    }

    protected function createFailureTransport(): ListableReceiverInterface&MessageCountAwareInterface&TransportInterface
    {
        global $DB;
        $DB = new FakeFailureDb();

        return new MoodleFailureTransport(self::TABLE);
    }

    protected function reopenFailureTransport(): ListableReceiverInterface&MessageCountAwareInterface&TransportInterface
    {
        return new MoodleFailureTransport(self::TABLE);
    }

    protected function createFactory(): DurableFailureTransportFactoryInterface
    {
        return new MoodleFailureTransportFactory(self::TABLE);
    }

    protected function dsn(): string
    {
        return MoodleFailureTransportFactory::SCHEME . MoodleFailureTransportFactory::HOST;
    }
}
