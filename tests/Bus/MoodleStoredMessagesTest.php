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

use context;
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Privacy\Contract\PersonalDataPlaceInterface;
use Middag\Framework\Privacy\PersonalData;
use Middag\Framework\Privacy\PlaceErasure;
use Middag\Framework\Privacy\StoredMessage;
use Middag\Framework\Privacy\StoredMessageKept;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleStoredMessages;
use Middag\Moodle\Privacy\PersonalPlaces;
use Middag\Moodle\Tests\Bus\Fixture\FakeFailureDb;
use Middag\Moodle\Tests\Bus\Fixture\GradeCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use TypeError;

/**
 * The messages of the failure table and of the adhoc queue of the plugin, as its
 * place of personal data reads and erases them.
 *
 * @internal
 */
#[CoversClass(MoodleStoredMessages::class)]
#[CoversClass(PersonalPlaces::class)]
final class MoodleStoredMessagesTest extends TestCase
{
    private const string TABLE = 'local_plugina_failed';

    private FakeFailureDb $db;

    protected function setUp(): void
    {
        global $DB;
        $DB = new FakeFailureDb();
        $this->db = $DB;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_lock_unavailable'], $GLOBALS['__middag_test_privacy_data']);
    }

    #[Test]
    public function aFailureOfThePersonIsErasedAlsoWhileItWaits(): void
    {
        for ($i = 0; $i < 101; ++$i) {
            (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(7, 'A'), [new DelayStamp(3_600_000)]));
        }

        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(8, 'B')));

        self::assertCount(101, $this->export(7));
        self::assertSame(['student' => 7, 'grade' => 'A', 'token' => '[REDACTED]'], $this->export(7)[0]['fields']);
        self::assertSame(101, $this->place()->erase(7)->erased);
        self::assertTrue($this->place()->erase(7)->nothingToErase());
        self::assertCount(1, $this->db->rows);
    }

    #[Test]
    public function aTaskThatWillStillRunIsKeptAndOneThatMoodleGaveUpIsErased(): void
    {
        $this->task(1, 12);
        $this->task(2, 0);

        self::assertSame(['task-1' => 'queued', 'task-2' => 'failed'], array_column($this->export(7), 'state', 'id'));
        $erasure = $this->place()->erase(7);

        self::assertSame([1, ['queued' => 1]], [$erasure->erased, $erasure->kept]);
        self::assertSame([1], array_keys($this->db->tasks));
    }

    #[Test]
    public function theReadingGoesOnAfterAnyMessage(): void
    {
        $this->task(3, 0);
        $this->task(5, 0);
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(7, 'A')));
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(7, 'B')));
        $store = new MoodleStoredMessages(self::TABLE, 'local_plugina', new CommandSerializer());
        $after = static fn (?string $id): array => array_map(static fn (StoredMessage $message): string => $message->id, iterator_to_array($store->messages($id), false));

        self::assertSame(['task-3', 'task-5', 'failed-1', 'failed-2'], $after(null));
        self::assertSame(['task-5', 'failed-1', 'failed-2'], $after('task-4'));
        self::assertSame(['failed-2'], $after('failed-1'));
    }

    #[Test]
    public function aTaskThatGetsItsAttemptsBackMeanwhileStays(): void
    {
        $this->task(3, 0);
        [$message] = iterator_to_array((new MoodleStoredMessages(self::TABLE, 'local_plugina', new CommandSerializer()))->messages(), false);
        $this->db->tasks[3]->attemptsavailable = 12;

        self::assertFalse($message->remove());
        self::assertArrayHasKey(3, $this->db->tasks);
    }

    #[Test]
    public function aFailureThatIsGoneIsNeitherErasedNorKept(): void
    {
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(7, 'A')));
        [$message] = iterator_to_array((new MoodleStoredMessages(self::TABLE, 'local_plugina', new CommandSerializer()))->messages(), false);
        $this->db->rows = [];

        self::assertNull($message->remove());
    }

    #[Test]
    public function aTaskThatAnotherProcessHoldsIsKept(): void
    {
        $this->task(1, 0);
        $GLOBALS['__middag_test_lock_unavailable'] = true;

        self::assertSame(['retrying' => 1], $this->place()->erase(7)->kept);
        self::assertCount(1, $this->db->tasks);
    }

    #[Test]
    public function theTasksOfAnotherPluginAndTheOnesThatAreNoMessageAreNotRead(): void
    {
        $this->task(1, 0, 'local_pluginb');
        $this->task(2, 0, class: stdClass::class);

        self::assertSame([], $this->export(7));
        self::assertTrue($this->place()->erase(7)->nothingToErase());
        self::assertCount(2, $this->db->tasks);
    }

    #[Test]
    public function whatCannotBeOpenedStopsNothing(): void
    {
        $this->db->addPoison();
        $this->task(1, 0);
        $this->db->tasks[1]->customdata = 'not json';
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(7, 'A')));

        self::assertCount(1, $this->export(7));
        self::assertSame(1, $this->place()->erase(7)->erased);
        self::assertCount(1, $this->db->rows);
        self::assertCount(1, $this->db->tasks);
    }

    /** Whatever the serializer throws. */
    #[Test]
    public function anErrorThatIsNotOfMessengerDoesNotStopTheReading(): void
    {
        $this->task(1, 0);
        $this->task(2, 0);
        $serializer = new class implements SerializerInterface {
            private int $calls = 0;

            public function decode(array $encodedEnvelope): Envelope
            {
                return ++$this->calls === 1 ? throw new TypeError('a header that is not a text') : new Envelope(new GradeCommand(7, 'A'));
            }

            public function encode(Envelope $envelope): array
            {
                return [];
            }
        };

        $messages = iterator_to_array((new MoodleStoredMessages(self::TABLE, 'local_plugina', $serializer))->messages(), false);

        self::assertSame(['task-1', 'task-2'], array_map(static fn (StoredMessage $message): string => $message->id, $messages));
        self::assertSame([false, true], array_map(static fn (StoredMessage $message): bool => $message->envelope instanceof Envelope, $messages));
    }

    /** Moodle has zero there in a task from before it kept the time. */
    #[Test]
    public function aTaskWithNoTimeOfCreationHasTheOneItWasToRunAt(): void
    {
        $this->task(1, 0);
        $this->db->tasks[1]->timecreated = 0;
        $this->db->tasks[1]->nextruntime = 1_600_000_000;

        self::assertStringStartsWith('2020-09-13', $this->export(7)[0]['since']);
    }

    #[Test]
    public function onlyTheMessagesSayWhyTheyStay(): void
    {
        $other = new class implements PersonalDataPlaceInterface {
            public static function name(): string
            {
                return 'plugin.grades';
            }

            public function export(int|string $person): iterable
            {
                yield ['id' => '1', 'kept_after_erasure' => StoredMessageKept::cases()[0]->value];
            }

            public function erase(int|string $person): PlaceErasure
            {
                return new PlaceErasure();
            }
        };
        $context = new context(3);
        $context->instanceid = 3;

        (new PersonalPlaces(new PersonalData(new ServiceLocator(['plugin.grades' => static fn (): PersonalDataPlaceInterface => $other]))))->export(3, $context);

        self::assertSame([['id' => '1', 'kept_after_erasure' => StoredMessageKept::cases()[0]->value]], $GLOBALS['__middag_test_privacy_data']['3/personaldata/plugin.grades/1']);
    }

    #[Test]
    public function theExportOfMoodleSaysWhatStaysAndWhy(): void
    {
        (new MoodleFailureTransport(self::TABLE))->send(new Envelope(new GradeCommand(8, 'secret of 8'), [new UserContextStamp(3)]));
        $context = new context(3);
        $context->instanceid = 3;

        (new PersonalPlaces(new PersonalData(new ServiceLocator([StoredMessagesPlace::name() => $this->place(...)]))))->export(3, $context);

        [$item] = $GLOBALS['__middag_test_privacy_data']['3/personaldata/middag.messages/1'];
        self::assertSame(['id', 'message', 'state', 'since', 'kept_after_erasure', 'kept_because'], array_keys($item));
        self::assertSame(GradeCommand::class, $item['message']);
        self::assertStringContainsString('stays after a request to delete your data: you only sent it', $item['kept_because']);
        self::assertStringNotContainsString('secret of 8', (string) json_encode($item));
    }

    #[Test]
    #[DataProvider('reasons')]
    public function aReasonIsExplainedAndAnUnknownOneDoesNotStopTheExport(string $reason, ?string $explanation): void
    {
        $messages = new class($reason) implements PersonalDataPlaceInterface {
            public function __construct(private readonly string $reason) {}

            public static function name(): string
            {
                return StoredMessagesPlace::name();
            }

            public function export(int|string $person): iterable
            {
                yield ['id' => '1', 'kept_after_erasure' => $this->reason];

                yield ['id' => '2'];
            }

            public function erase(int|string $person): PlaceErasure
            {
                return new PlaceErasure();
            }
        };
        $context = new context(3);
        $context->instanceid = 3;

        (new PersonalPlaces(new PersonalData(new ServiceLocator([StoredMessagesPlace::name() => static fn (): PersonalDataPlaceInterface => $messages]))))->export(3, $context);

        [$kept, $next] = $GLOBALS['__middag_test_privacy_data']['3/personaldata/middag.messages/1'];
        self::assertSame($reason, $kept['kept_after_erasure']);
        self::assertSame($explanation !== null, array_key_exists('kept_because', $kept));
        self::assertStringContainsString((string) $explanation, $kept['kept_because'] ?? '');
        self::assertSame(['id' => '2'], $next);
    }

    /**
     * @return iterable<string, array{string, null|string}>
     */
    public static function reasons(): iterable
    {
        yield 'only sent' => [StoredMessageKept::OnlySent->value, 'you only sent it'];

        yield 'queued' => [StoredMessageKept::Queued->value, 'while it waits to run'];

        yield 'retrying' => [StoredMessageKept::Retrying->value, 'while it is being repeated'];

        yield 'one that a later framework may add' => ['a_later_reason', null];
    }

    private function task(int $id, int $attempts, string $component = 'local_plugina', string $class = QueueTask::class): void
    {
        $task = new stdClass();
        $task->id = $id;
        $task->component = $component;
        $task->classname = '\\' . $class;
        $task->customdata = json_encode((new CommandSerializer())->encode(new Envelope(new GradeCommand(7, 'A'))) + ['transport' => 'async'], JSON_THROW_ON_ERROR);
        $task->attemptsavailable = $attempts;
        $task->timecreated = 1_700_000_000;
        $this->db->tasks[$id] = $task;
    }

    private function place(): StoredMessagesPlace
    {
        return new StoredMessagesPlace(new MoodleStoredMessages(self::TABLE, 'local_plugina', new CommandSerializer()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function export(int $person): array
    {
        return iterator_to_array($this->place()->export($person), false);
    }
}
