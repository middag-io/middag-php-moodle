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

use Middag\Moodle\Bus\OneEnvelopeReceiver;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * The receiver yields the envelope once and carries the Moodle task id as the
 * `TransportMessageIdStamp`; ack and reject only mark it finished.
 *
 * @internal
 */
#[CoversClass(OneEnvelopeReceiver::class)]
final class OneEnvelopeReceiverTest extends TestCase
{
    #[Test]
    public function itYieldsTheEnvelopeOnce(): void
    {
        $envelope = (new Envelope(new QueuedCommand()))->with(new TransportMessageIdStamp(12));
        $receiver = new OneEnvelopeReceiver($envelope);

        $first = iterator_to_array($receiver->get(), false);

        self::assertSame([$envelope], $first);
        self::assertSame(12, $first[0]->last(TransportMessageIdStamp::class)?->getId());
        self::assertSame([], iterator_to_array($receiver->get(), false));
    }

    #[Test]
    public function ackAndRejectOnlyMarkItFinished(): void
    {
        $envelope = new Envelope(new QueuedCommand());

        foreach (['ack', 'reject'] as $method) {
            $receiver = new OneEnvelopeReceiver($envelope);
            iterator_to_array($receiver->get(), false);

            self::assertFalse($receiver->isFinished());

            $receiver->{$method}($envelope);

            self::assertTrue($receiver->isFinished());
        }
    }
}
