<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Throwable;

/**
 * Keeps in the plugin's failure table a queued row that did not run, so that it
 * is not lost (MDL-027, item 11).
 *
 * A row that cannot be decoded is kept as it was read. It is counted with the
 * failures and is not listed: only who has the table can read it. A row that
 * waits for a person is kept as any failure is, so it is listed and can be
 * repeated.
 *
 * @internal
 */
final readonly class UnreadableRows
{
    public function __construct(private string $table) {}

    /** What a command that counts the failures says about these rows. */
    public function note(): string
    {
        return sprintf('A message that cannot be read is counted and not listed: it is in the table "%s".', $this->table);
    }

    /**
     * @throws TransportException when the table does not accept the row; the message names no content
     */
    public function keep(string $customData, string $transport): void
    {
        global $DB;

        $data = json_decode($customData, true);
        $body = is_array($data) && is_string($data['body'] ?? null) ? $data['body'] : null;

        $row = new stdClass();
        $row->body = $body ?? $customData;
        $row->headers = (string) json_encode($body === null ? [] : ($data['headers'] ?? []), JSON_PARTIAL_OUTPUT_ON_ERROR);
        $row->transport = $transport;
        $row->timecreated = MoodleClock::time();
        $row->availableat = $row->timecreated;

        try {
            $DB->insert_record($this->table, $row);
        } catch (Throwable $throwable) {
            throw new TransportException('The failure table did not accept the unreadable row.', 0, $throwable);
        }
    }

    /**
     * The messages that Moodle gave up on, some at a time.
     */
    public function takeGivenUp(GivenUpTasks $tasks): void
    {
        $tasks->moveInto(new MoodleFailureTransport($this->table), GivenUpTasks::BATCH);
    }

    /**
     * Without the stamp of a failure, the repetition would be a first delivery
     * again: refused by its deadline, and with a new row each time.
     *
     * @throws TransportException when the table does not accept the row
     */
    public function hold(Envelope $envelope, string $transport): void
    {
        (new MoodleFailureTransport($this->table))
            ->send($envelope->withoutAll(DelayStamp::class)->with(new SentToFailureTransportStamp($transport)));
    }
}
