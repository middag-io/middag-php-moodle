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
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * A `DelayStamp` sets the next run time of the task: Moodle's clock plus the
 * delay in whole seconds, rounded up; zero or less, or no stamp, leaves it
 * unset, which Moodle turns into "due now".
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
final class MoodleAdhocTransportDelayTest extends TransportTestCase
{
    #[Test]
    #[DataProvider('delays')]
    public function theDelaySetsTheNextRunTime(?int $milliseconds, ?int $expected): void
    {
        self::assertSame(1_000_000, LiveAdhocQueue::$now);

        $stamps = $milliseconds === null ? [] : [new DelayStamp($milliseconds)];
        $task = $this->send($this->transport(), new Envelope(new QueuedCommand(), $stamps));

        self::assertSame($expected, $task->get_next_run_time());
    }

    /**
     * @return iterable<string, array{?int, ?int}>
     */
    public static function delays(): iterable
    {
        yield 'no stamp' => [null, null];

        yield 'zero' => [0, null];

        yield 'negative' => [-500, null];

        yield 'one millisecond rounds up' => [1, 1_000_001];

        yield 'a whole second' => [1000, 1_000_001];

        yield 'a second and a bit' => [1001, 1_000_002];

        yield 'ten minutes' => [600_000, 1_000_600];
    }
}
