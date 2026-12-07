<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * On a real database the failure table of the fixture has `availableat`, and
 * the transport reads only available rows through `get()` and `all()` while
 * `find()` reaches a row that waits (MDL-027, item 27).
 *
 * @internal
 */
#[CoversNothing]
final class FailureTransportAvailabilityTest extends MoodleSiteTestCase
{
    #[Test]
    public function aDelayedRowWaitsAndARowWithoutADelayIsRead(): void
    {
        global $DB;

        $transport = new MoodleFailureTransport('local_fixtureone_failed');
        $marker = 'available' . bin2hex(random_bytes(4));
        $ids = [];

        try {
            $delayed = $transport->send(new Envelope(new FixtureCommand($marker . '-delayed'), [new SentToFailureTransportStamp('async'), new DelayStamp(3_600_000)]));
            $now = $transport->send(new Envelope(new FixtureCommand($marker . '-now'), [new SentToFailureTransportStamp('async')]));
            $ids = [(int) $delayed->last(TransportMessageIdStamp::class)?->getId(), (int) $now->last(TransportMessageIdStamp::class)?->getId()];

            $row = $DB->get_record('local_fixtureone_failed', ['id' => $ids[0]], '*', MUST_EXIST);
            self::assertGreaterThanOrEqual((int) $row->timecreated + 3600, (int) $row->availableat, 'the delay is stored');

            $listed = array_map(static fn (Envelope $envelope): string => self::markerOf($envelope), iterator_to_array($transport->all(), false));

            self::assertContains($marker . '-now', $listed);
            self::assertNotContains($marker . '-delayed', $listed, 'all() does not list a row before its time');

            foreach ($transport->get() as $envelope) {
                self::assertNotSame($marker . '-delayed', self::markerOf($envelope), 'get() does not yield a row before its time');
            }

            $found = $transport->find($ids[0]);
            self::assertInstanceOf(Envelope::class, $found, 'find() reaches a row that waits');
            self::assertSame($marker . '-delayed', self::markerOf($found));
        } finally {
            foreach ($ids as $id) {
                $DB->delete_records('local_fixtureone_failed', ['id' => $id]);
            }
        }
    }

    private static function markerOf(Envelope $envelope): string
    {
        $message = $envelope->getMessage();

        return $message instanceof FixtureCommand ? $message->marker : '';
    }
}
