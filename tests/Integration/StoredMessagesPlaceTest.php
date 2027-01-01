<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Privacy\Conformance\PersonalDataPlaceConformanceTestCase;
use Middag\Framework\Privacy\Contract\PersonalDataPlaceInterface;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleStoredMessages;
use Middag\Moodle\Tests\Integration\Fixture\FixtureGradeCommand;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;

/**
 * The personal data kit of the framework over the failure table of a plugin, on a
 * real database.
 *
 * @internal
 */
final class StoredMessagesPlaceTest extends PersonalDataPlaceConformanceTestCase
{
    private const string TABLE = 'local_fixtureone_failed';

    protected function setUp(): void
    {
        $this->clear();
    }

    protected function tearDown(): void
    {
        $this->clear();
    }

    /**
     * Moodle gives a task its attempts back when the same one is queued again.
     */
    #[Test]
    public function aTaskThatMoodleRevivedAfterTheReadingStays(): void
    {
        global $DB;

        $data = (new CommandSerializer())->encode(new Envelope(new FixtureGradeCommand(900_007, 'A'))) + ['transport' => 'async'];
        $id = (int) $DB->insert_record('task_adhoc', ['component' => 'local_fixtureone', 'classname' => '\local_fixtureone\task\queue_task', 'nextruntime' => time(), 'timecreated' => time(), 'attemptsavailable' => 0, 'customdata' => json_encode($data)]);

        try {
            [$message] = iterator_to_array((new MoodleStoredMessages(self::TABLE, 'local_fixtureone', new CommandSerializer()))->messages(), false);
            $DB->set_field('task_adhoc', 'attemptsavailable', 12, ['id' => $id]);
            self::assertFalse($message->remove());
            self::assertTrue($DB->record_exists('task_adhoc', ['id' => $id]));

            $DB->set_field('task_adhoc', 'attemptsavailable', 0, ['id' => $id]);
            self::assertTrue($message->remove());
            self::assertNull($message->remove());
        } finally {
            $DB->delete_records('task_adhoc', ['id' => $id]);
        }
    }

    protected function createPlace(): PersonalDataPlaceInterface
    {
        return new StoredMessagesPlace(new MoodleStoredMessages(self::TABLE, 'local_fixtureone', new CommandSerializer()));
    }

    protected function person(): int
    {
        return 900_007;
    }

    protected function anotherPerson(): int
    {
        return 900_008;
    }

    protected function personWithNoData(): int
    {
        return 900_009;
    }

    protected function store(int|string $person): string
    {
        $grade = 'grade ' . bin2hex(random_bytes(6));
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new FixtureGradeCommand((int) $person, $grade), [new UserContextStamp(900_010)]));

        return $grade;
    }

    private function clear(): void
    {
        global $DB;

        $DB->delete_records(self::TABLE);
    }
}
