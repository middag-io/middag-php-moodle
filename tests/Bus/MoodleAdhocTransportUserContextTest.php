<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\AdhocUserId;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Exception\LoginAsDispatchException;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\TransportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;

/**
 * The user context id of the stamp is checked when the message is sent: an
 * integer above zero and a decimal string are accepted, `null` and no stamp
 * name no user, and anything else is refused before a task is queued. The id
 * is never cast. The task carries no user in any case: the user travels in the
 * envelope (MDL-027, item 5), because cron deletes a task whose user is no
 * longer active before it runs. Under login-as, outside a CLI script, a
 * stamp that names a user is refused: the message would run later as the user
 * logged in as, without the limit of the login-as.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
#[CoversClass(AdhocUserId::class)]
final class MoodleAdhocTransportUserContextTest extends TransportTestCase
{
    #[Test]
    #[DataProvider('accepted')]
    public function anAcceptedIdTravelsInTheEnvelopeAndTheTaskHasNoUser(int|string|null $id, ?int $expected): void
    {
        $task = $this->send($this->transport(), new Envelope(new QueuedCommand(), [new UserContextStamp($id)]));

        self::assertNull($task->get_userid());
        $data = json_decode((string) $task->get_custom_data_as_string(), true);
        self::assertIsArray($data);
        $headers = \is_array($data['headers'] ?? null) ? $data['headers'] : json_decode((string) ($data['headers'] ?? ''), true);
        self::assertSame($expected, AdhocUserId::ofEnvelope((new CommandSerializer())->decode(['body' => $data['body'], 'headers' => $headers])));
    }

    /**
     * @return iterable<string, array{null|int|string, ?int}>
     */
    public static function accepted(): iterable
    {
        yield 'an integer' => [7, 7];

        yield 'a decimal string' => ['42', 42];

        yield 'null' => [null, null];
    }

    #[Test]
    public function noStampSetsNoUser(): void
    {
        $task = $this->send($this->transport(), new Envelope(new QueuedCommand()));

        self::assertNull($task->get_userid());
    }

    #[Test]
    #[DataProvider('accepted')]
    public function underLoginAsAStampThatNamesAUserIsRefused(int|string|null $id, ?int $expected): void
    {
        $this->asLoginAs(function () use ($id, $expected): void {
            $envelope = new Envelope(new QueuedCommand(), [new UserContextStamp($id)]);

            if ($expected === null) {
                self::assertNull($this->send($this->transport(), $envelope)->get_userid());

                return;
            }

            try {
                $this->transport()->send($envelope);
                self::fail('A stamped user must be refused under login-as.');
            } catch (LoginAsDispatchException) {
                self::assertSame(0, $this->adhoc->queued, 'nothing is queued');
            }
        });
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function inACliScriptAStampedUserIsQueuedUnlessItActsAsAnother(): void
    {
        \define('CLI_SCRIPT', true);
        $envelope = new Envelope(new QueuedCommand(), [new UserContextStamp(7)]);

        self::assertNull($this->send($this->transport(), $envelope)->get_userid(), 'the user travels in the envelope');
        self::assertSame(1, $this->adhoc->queued);

        $this->expectException(LoginAsDispatchException::class);
        $this->asLoginAs(fn (): Envelope => $this->transport()->send($envelope));
    }

    #[Test]
    public function underLoginAsNoStampIsQueuedWithNoUser(): void
    {
        $this->asLoginAs(function (): void {
            self::assertNull($this->send($this->transport(), new Envelope(new QueuedCommand()))->get_userid());
        });
    }

    #[Test]
    #[DataProvider('refused')]
    public function aRefusedIdThrowsBeforeTheTaskIsQueued(int|string $id): void
    {
        try {
            $this->transport()->send(new Envelope(new QueuedCommand(), [new UserContextStamp($id)]));
            self::fail('The id must be refused.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->adhoc->queued);
        }
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function refused(): iterable
    {
        yield 'zero' => [0];

        yield 'a negative integer' => [-3];

        yield 'zero as a string' => ['0'];

        yield 'a leading zero' => ['007'];

        yield 'a sign' => ['+5'];

        yield 'a space' => [' 5'];

        yield 'a word' => ['abc'];

        yield 'a uuid' => ['6f1c7c0e-8f3b-4c43-9b65-0f1f2f0f4f41'];

        yield 'beyond the integer range' => ['99999999999999999999'];
    }

    private function asLoginAs(callable $run): void
    {
        $previous = $GLOBALS['USER'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 5, 'realuser' => 2];

        try {
            $run();
        } finally {
            $GLOBALS['USER'] = $previous;
        }
    }
}
