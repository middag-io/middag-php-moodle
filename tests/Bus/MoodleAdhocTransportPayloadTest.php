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

use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Stamp\StampInterface;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * The custom data of the task is `body`, `headers` and `transport`, and only
 * the stamps the serializer writes survive.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleAdhocTransportPayloadTest extends TransportTestCase
{
    #[Test]
    public function theCustomDataHoldsBodyHeadersAndTransport(): void
    {
        $task = $this->send($this->transport('async'), new Envelope(new QueuedCommand('x')));

        $data = json_decode((string) $task->get_custom_data_as_string(), true);

        self::assertIsArray($data);
        self::assertSame(['body', 'headers', 'transport'], array_keys($data));
        self::assertSame('async', $data['transport']);
        self::assertSame('{"value":"x","mode":"ok"}', $data['body']);
        self::assertSame(QueuedCommand::class, $data['headers']['type']);
    }

    #[Test]
    public function onlyTheStampsOfTheClosedListSurvive(): void
    {
        $other = new class implements StampInterface {};
        $task = $this->send($this->transport(), new Envelope(new QueuedCommand(), [
            new BusNameStamp('messenger.bus.default'),
            new TransportMessageIdStamp(9),
            $other,
        ]));

        $data = json_decode((string) $task->get_custom_data_as_string(), true);

        self::assertSame(['type', 'X-Message-Stamp-bus-name'], array_keys($data['headers']));
    }
}
