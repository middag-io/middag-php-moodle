<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Middag\Moodle\Logging\ErrorLogLogger;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Throwable;

/**
 * A durable failure transport over a table the consumer declares.
 *
 * The consumer creates the table in its own `db/install.xml` and changes it in
 * its own `db/upgrade.php` (see the decision record for the definition); the
 * library ships no `install.xml` and no retention. A row leaves the table when
 * its message is retried or removed: `ack()` and `reject()` delete it.
 *
 * Until then the row keeps the whole content of the message, never a secret, and
 * the plugin sets the retention. The table is in the privacy tool of Moodle by
 * itself ({@see StoredMessagesPlace}); a message that carries data of a person
 * says whose it is.
 *
 * A row is available from its `availableat` time on: the write time plus the
 * envelope's `DelayStamp`. `get()` and `all()` read only available rows and
 * `find()` reads any row, as Symfony's Doctrine transport does, so a message
 * that fails again under `messenger:failed:retry` waits for its retry delay
 * instead of coming back at once. `getMessageCount()` counts the available rows.
 *
 * Work that Moodle gave up on, a row of `task_adhoc` with no attempt left,
 * moves into the table when the failures are listed or counted, if the
 * component is named. Moodle deletes such a row by itself after its retention,
 * four weeks by default.
 *
 * The class reads Moodle's `$DB` at call time and holds no connection, so a
 * consumer may build it outside the kernel with the table name alone, as a
 * Symfony transport is built: in its `db/upgrade.php`, or on a site where the
 * plugin's kernel does not boot. The serializer defaults to the framework's
 * `CommandSerializer`, the one the kernel's transport uses.
 * The table name comes from the plugin's code, never from input.
 *
 * @api
 */
final readonly class MoodleFailureTransport implements TransportInterface, ListableReceiverInterface, MessageCountAwareInterface
{
    /** The conventional name of the failure transport. */
    public const string NAME = 'failed';

    /**
     * @param string           $table     the table name without the Moodle prefix
     * @param null|string      $component the plugin whose given up tasks are listed too
     * @param null|QueuedTurns $turns     told of each one that moves, so the next run of its command does not wait
     */
    public function __construct(
        private string $table,
        private SerializerInterface $serializer = new CommandSerializer(),
        private ?LoggerInterface $logger = null,
        private ?string $component = null,
        private ?QueuedTurns $turns = null,
    ) {}

    public function send(Envelope $envelope): Envelope
    {
        global $DB;

        $failed = $envelope->last(SentToFailureTransportStamp::class);
        $encoded = $this->serializer->encode($envelope);

        $row = new stdClass();
        $row->body = $encoded['body'];
        $row->headers = json_encode($encoded['headers'] ?? [], JSON_THROW_ON_ERROR);
        $row->transport = $failed instanceof SentToFailureTransportStamp ? $failed->getOriginalReceiverName() : '';
        $row->timecreated = MoodleClock::time();
        $row->availableat = $row->timecreated + $this->delayInSeconds($envelope);

        try {
            $id = $DB->insert_record($this->table, $row);
        } catch (Throwable $throwable) {
            throw new TransportException('The failure table did not accept the message.', 0, $throwable);
        }

        if (!is_int($id) && !is_string($id)) {
            throw new TransportException('The failure table did not accept the message.');
        }

        return $envelope->with(new TransportMessageIdStamp((int) $id));
    }

    /**
     * The available row that became available first and can be decoded.
     *
     * @return iterable<Envelope>
     */
    public function get(): iterable
    {
        $this->takeGivenUp();

        foreach ($this->rows(1, 'availableat ASC, id ASC') as $envelope) {
            return [$envelope];
        }

        return [];
    }

    public function ack(Envelope $envelope): void
    {
        $this->delete($envelope);
    }

    public function reject(Envelope $envelope): void
    {
        $this->delete($envelope);
    }

    /**
     * The available rows in id order.
     *
     * @return iterable<Envelope>
     */
    public function all(?int $limit = null): iterable
    {
        $this->takeGivenUp();

        return $this->rows($limit, 'id ASC');
    }

    /**
     * The row with this id, available or not, as Symfony's Doctrine receiver
     * finds it: `messenger:failed:retry <id>` and `messenger:failed:remove <id>`
     * reach a message that waits for its delay.
     */
    public function find(mixed $id): ?Envelope
    {
        global $DB;

        if (!is_int($id) && (!is_string($id) || !ctype_digit($id))) {
            return null;
        }

        $row = $DB->get_record($this->table, ['id' => (int) $id]);

        return $row instanceof stdClass ? $this->decode($row) : null;
    }

    /**
     * The available rows, the ones `all()` reads, undecodable ones included.
     */
    public function getMessageCount(): int
    {
        global $DB;

        $this->takeGivenUp();

        try {
            return (int) $DB->count_records_select($this->table, 'availableat <= :now', ['now' => MoodleClock::time()]);
        } catch (Throwable $throwable) {
            throw new TransportException(sprintf('The failure table "%s" could not be counted.', $this->table), 0, $throwable);
        }
    }

    private function takeGivenUp(): void
    {
        if ($this->component !== null) {
            (new GivenUpTasks($this->component, $this->serializer, $this->logger ?? ErrorLogLogger::filtered(), $this->turns))->moveInto($this);
        }
    }

    /**
     * @return list<Envelope>
     */
    private function rows(?int $limit, string $sort): array
    {
        global $DB;

        $envelopes = [];

        try {
            $records = $DB->get_recordset_select($this->table, 'availableat <= :now', ['now' => MoodleClock::time()], $sort);
        } catch (Throwable $throwable) {
            throw new TransportException(sprintf('The failure table "%s" could not be read: it needs the columns of the definition in MDL-027 item 28, availableat included.', $this->table), 0, $throwable);
        }

        try {
            foreach ($records as $row) {
                $envelope = $this->decode($row);

                if ($envelope instanceof Envelope) {
                    $envelopes[] = $envelope;
                }

                if ($limit !== null && count($envelopes) >= $limit) {
                    break;
                }
            }
        } finally {
            $records->close();
        }

        return $envelopes;
    }

    /**
     * The `DelayStamp` in whole seconds, rounded up, so a positive delay never
     * makes a row available within the second it was written.
     */
    private function delayInSeconds(Envelope $envelope): int
    {
        $delay = $envelope->last(DelayStamp::class);

        return $delay instanceof DelayStamp && $delay->getDelay() > 0 ? (int) ceil($delay->getDelay() / 1000) : 0;
    }

    private function delete(Envelope $envelope): void
    {
        global $DB;

        $stamp = $envelope->last(TransportMessageIdStamp::class);

        if (!$stamp instanceof TransportMessageIdStamp) {
            throw new TransportException('The envelope carries no failure table row id.');
        }

        $DB->delete_records($this->table, ['id' => (int) $stamp->getId()]);
    }

    /**
     * The envelope of a row, or null for a row that cannot be decoded (logged, no payload).
     */
    private function decode(stdClass $row): ?Envelope
    {
        try {
            $headers = json_decode((string) $row->headers, true, 512, JSON_THROW_ON_ERROR);
            $envelope = $this->serializer->decode(['body' => (string) $row->body, 'headers' => $headers]);

            if ($envelope->getMessage() instanceof MessageDecodingFailedException) {
                return $this->skip($row);
            }
        } catch (Throwable) {
            return $this->skip($row);
        }

        return $envelope->with(new TransportMessageIdStamp((int) $row->id));
    }

    private function skip(stdClass $row): null
    {
        ($this->logger ?? ErrorLogLogger::filtered())->error(sprintf(
            'The failure transport "%s" skipped the row %d: it cannot be decoded.',
            self::NAME,
            (int) $row->id,
        ));

        return null;
    }
}
