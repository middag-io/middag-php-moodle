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

use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\LostDelivery;
use Middag\Moodle\Tests\Bus\Fixture\HeldCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;

/**
 * A user stamp id that is not accepted, or that differs from the task's user,
 * is logged, runs no handler and no Worker, and the task completes. An accepted
 * id that agrees with the task runs the message.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
#[CoversClass(LostDelivery::class)]
final class AbstractMessengerAdhocTaskUserContextTest extends QueueTestCase
{
    #[Test]
    #[DataProvider('refused')]
    public function aStampThatIsNotAcceptedOrDiffersIsLoggedAndTheTaskCompletes(int|string $stamped, ?int $owner): void
    {
        $task = $this->craft(new Envelope(new QueuedCommand('secret-value'), [new UserContextStamp($stamped)]), $owner);

        $task->execute();

        self::assertSame([], QueuedCommandHandler::$handled);
        $errors = $this->logged('error');

        self::assertCount(1, $errors);
        self::assertStringNotContainsString('secret-value', $errors[0]);
        self::assertSame([], $this->logged('critical'));
    }

    /**
     * @return iterable<string, array{int|string, ?int}>
     */
    public static function refused(): iterable
    {
        yield 'a word' => ['abc', 5];

        yield 'zero' => [0, 5];

        yield 'a negative id' => [-5, 5];

        yield 'a padded string' => [' 5', 5];

        yield 'another user, on a task queued with a user by an earlier release' => [6, 5];
    }

    #[Test]
    public function aRowThatCannotBeDecodedIsKeptAsReadAndTheTaskCompletes(): void
    {
        $task = $this->craft(new Envelope(new QueuedCommand('x')));
        $task->set_custom_data(['body' => 'not json', 'headers' => ['type' => 'Nothing'], 'transport' => 'async']);

        $task->execute();

        self::assertSame([], QueuedCommandHandler::$handled);
        self::assertCount(1, $this->db->rows);
        $row = (array) reset($this->db->rows);
        self::assertSame('not json', $row['body']);
        self::assertSame('{"type":"Nothing"}', $row['headers']);
        self::assertSame('async', $row['transport']);
    }

    #[Test]
    public function aTypeThatRepeatsRunsAgainAfterALostDelivery(): void
    {
        $task = $this->craft(new Envelope(new QueuedCommand('again')));
        $this->db->tasks[(int) $task->get_id()] = (object) ['firststartingtime' => 100, 'timestarted' => 200];

        $task->execute();

        self::assertSame(['again'], QueuedCommandHandler::$handled);
        self::assertSame([], $this->db->rows);
    }

    #[Test]
    public function aTypeThatWaitsForAPersonIsHeldAfterALostDelivery(): void
    {
        $task = $this->craft(new Envelope(new HeldCommand()));
        $this->db->tasks[(int) $task->get_id()] = (object) ['firststartingtime' => 100, 'timestarted' => 200];

        $task->execute();

        self::assertCount(1, $this->db->rows);
    }

    #[Test]
    public function aStampedMessageOnATaskWithNoUserRunsTheMessage(): void
    {
        // The adapter queues tasks without a user: the user is in the envelope.
        $task = $this->craft(new Envelope(new QueuedCommand('theirs'), [new UserContextStamp(5)]));

        $task->execute();

        self::assertSame(['theirs'], QueuedCommandHandler::$handled);
        self::assertSame([], $this->logged('error'));
    }

    #[Test]
    public function aStampThatAgreesWithTheTaskRunsTheMessage(): void
    {
        $task = $this->craft(new Envelope(new QueuedCommand('mine'), [new UserContextStamp('5')]), 5);

        $task->execute();

        self::assertSame(['mine'], QueuedCommandHandler::$handled);
        self::assertSame([], $this->logged('error'));
    }

    #[Test]
    public function aMessageWithNoStampRunsForAnyTaskUser(): void
    {
        $this->craft(new Envelope(new QueuedCommand('anyone')), 7)->execute();

        self::assertSame(['anyone'], QueuedCommandHandler::$handled);
    }
}
