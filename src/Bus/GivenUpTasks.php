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

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Throwable;

/**
 * The messages of a plugin whose adhoc task has no attempt left.
 *
 * Moodle stops running such a row and deletes it after its retention. A row
 * that cannot be read stays where Moodle left it.
 *
 * @internal
 */
final readonly class GivenUpTasks
{
    public function __construct(
        private string $component,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
    ) {}

    /**
     * A failure here is logged and never hides what the failures already hold.
     */
    public function moveInto(SenderInterface $failures): void
    {
        global $DB;

        try {
            $tasks = $DB->get_records_select('task_adhoc', 'component = :component AND attemptsavailable = 0', ['component' => $this->component]);

            foreach ($tasks as $task) {
                if (!is_a(ltrim((string) $task->classname, '\\'), AbstractMessengerAdhocTask::class, true)) {
                    continue;
                }

                $data = json_decode((string) $task->customdata, true);

                if (!is_array($data)) {
                    continue;
                }

                $envelope = $this->serializer->decode(['body' => $data['body'] ?? null, 'headers' => $data['headers'] ?? null]);

                if ($envelope->getMessage() instanceof MessageDecodingFailedException) {
                    continue;
                }

                $failures->send($envelope->with(new SentToFailureTransportStamp((string) ($data[MoodleAdhocTransport::TRANSPORT_KEY] ?? ''))));
                $DB->delete_records('task_adhoc', ['id' => $task->id]);
            }
        } catch (Throwable $throwable) {
            $this->logger->error(sprintf('The tasks that Moodle gave up could not be taken into the failures (%s).', $throwable::class));
        }
    }
}
