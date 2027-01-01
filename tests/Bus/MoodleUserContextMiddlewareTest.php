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

use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * A received message runs as the Moodle user of its stamp and the previous user
 * is restored; a refused stamp, a missing user and an inactive user throw
 * `UnrecoverableMessageHandlingException`; a message that was not received never
 * switches user.
 *
 * @internal
 */
#[CoversClass(MoodleUserContextMiddleware::class)]
final class MoodleUserContextMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        global $USER;
        $USER = new stdClass();
        $USER->id = 0;

        $GLOBALS['__middag_test_cron_sets_user'] = true;
        unset($GLOBALS['__middag_test_cron_user'], $GLOBALS['__middag_test_missing_users'], $GLOBALS['__middag_test_inactive_users']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cron_sets_user'], $GLOBALS['__middag_test_cron_user'], $GLOBALS['__middag_test_missing_users'], $GLOBALS['__middag_test_inactive_users'], $GLOBALS['__middag_test_user_record']);
    }

    #[Test]
    #[DataProvider('refusedUsers')]
    public function aSuspendedOrNologinUserIsUnrecoverable(object $user): void
    {
        $GLOBALS['__middag_test_user_record'] = $user;
        $ran = false;

        try {
            $this->handle($this->received(5), static function () use (&$ran): void {
                $ran = true;
            });
            self::fail('A suspended or nologin user must be refused, as cron does.');
        } catch (UnrecoverableMessageHandlingException) {
            self::assertFalse($ran);
            self::assertSame(0, $GLOBALS['USER']->id);
        }
    }

    /**
     * @return iterable<string, array{object}>
     */
    public static function refusedUsers(): iterable
    {
        yield 'suspended' => [(object) ['id' => 5, 'auth' => 'manual', 'suspended' => 1]];

        yield 'nologin' => [(object) ['id' => 5, 'auth' => 'nologin', 'suspended' => 0]];
    }

    #[Test]
    public function aReceivedMessageRunsAsItsUserAndTheUserIsRestored(): void
    {
        $seen = [];
        $envelope = $this->received(5);

        $this->handle($envelope, function () use (&$seen): void {
            $seen[] = $GLOBALS['USER']->id;
        });

        self::assertSame([5], $seen);
        self::assertSame(0, $GLOBALS['USER']->id);
    }

    #[Test]
    public function theUserIsRestoredWhenTheHandlerThrows(): void
    {
        try {
            $this->handle($this->received(5), static function (): never {
                throw new RuntimeException('handler');
            });
            self::fail('The exception must pass through.');
        } catch (RuntimeException) {
            self::assertSame(0, $GLOBALS['USER']->id);
        }
    }

    #[Test]
    public function theEmptyUserIsRestoredWithoutLoggingInTheCronUser(): void
    {
        $empty = $GLOBALS['USER'];

        $this->handle($this->received(5), static function (): void {});

        self::assertSame($empty, $GLOBALS['USER'], 'setup_user(null) would log in the admin');
        self::assertSame(5, $GLOBALS['__middag_test_cron_user']->id);
    }

    #[Test]
    public function aPreviousRealUserIsSetUpAgain(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 7];

        $this->handle($this->received(5), static function (): void {});

        self::assertSame(7, $GLOBALS['USER']->id);
        self::assertSame(7, $GLOBALS['__middag_test_cron_user']->id);
    }

    #[Test]
    public function theUserOfTheTaskIsLeftAlone(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 5];
        unset($GLOBALS['__middag_test_cron_user']);

        $this->handle($this->received(5), static function (): void {});

        self::assertArrayNotHasKey('__middag_test_cron_user', $GLOBALS, 'cron already set the user up');
    }

    #[Test]
    public function aHandlerThatSwitchesTheUserOfTheTaskDoesNotLeakIt(): void
    {
        $owner = (object) ['id' => 5];
        $GLOBALS['USER'] = $owner;

        $this->handle($this->received(5), static function (): void {
            $GLOBALS['USER'] = (object) ['id' => 2];
        });

        self::assertSame($owner, $GLOBALS['USER'], 'the user of the task is put back');
    }

    #[Test]
    public function inAWebRequestAHandlerThatSwitchesTheUserIsUndoneWithoutCron(): void
    {
        // A sync:// handler in a web request: cron::setup_user() refuses there.
        $GLOBALS['__middag_test_web'] = true;
        $owner = (object) ['id' => 5];
        $GLOBALS['USER'] = $owner;

        try {
            $this->handle($this->received(5), static function (): void {
                $GLOBALS['USER'] = (object) ['id' => 2];
            });

            self::assertSame($owner, $GLOBALS['USER'], 'the user of the request is put back');
        } finally {
            unset($GLOBALS['__middag_test_web']);
        }
    }

    #[Test]
    public function aHandlerThatSwitchesTheEmptyUserDoesNotLeakIt(): void
    {
        $empty = (object) ['id' => 0];
        $GLOBALS['USER'] = $empty;
        unset($GLOBALS['__middag_test_cron_user']);

        $this->handle(new Envelope(new QueuedCommand(), [new ReceivedStamp('async')]), static function (): void {
            $GLOBALS['USER'] = (object) ['id' => 2];
        });

        self::assertSame($empty, $GLOBALS['USER'], 'the empty user is put back');
        self::assertArrayNotHasKey('__middag_test_cron_user', $GLOBALS, 'never through cron::setup_user()');
    }

    #[Test]
    public function aMessageThatWasNotReceivedNeverSwitchesUser(): void
    {
        $seen = [];

        $this->handle(new Envelope(new QueuedCommand(), [new UserContextStamp(5)]), function () use (&$seen): void {
            $seen[] = $GLOBALS['USER']->id;
        });

        self::assertSame([0], $seen);
        self::assertArrayNotHasKey('__middag_test_cron_user', $GLOBALS);
    }

    #[Test]
    #[DataProvider('unstampedOrNull')]
    public function aReceivedMessageWithNoUserRunsAsTheEmptyUserNotTheCronUser(array $stamps): void
    {
        // Under cron, $USER is the cron user, who is the administrator.
        $admin = (object) ['id' => 2, 'username' => 'admin'];
        $GLOBALS['USER'] = $admin;
        unset($GLOBALS['__middag_test_cron_user']);
        $seen = [];

        $this->handle(new Envelope(new QueuedCommand(), $stamps), static function () use (&$seen): void {
            $seen[] = $GLOBALS['USER']->id;
        });

        self::assertSame([0], $seen, 'the handler runs as no user');
        self::assertSame($admin, $GLOBALS['USER'], 'the previous user is put back as it was');
        self::assertArrayNotHasKey('__middag_test_cron_user', $GLOBALS, 'never through cron::setup_user()');
    }

    /**
     * @return iterable<string, array{list<object>}>
     */
    public static function unstampedOrNull(): iterable
    {
        yield 'no stamp' => [[new ReceivedStamp('async')]];

        yield 'a null stamp' => [[new UserContextStamp(null), new ReceivedStamp('async')]];
    }

    #[Test]
    public function theCronUserIsPutBackWhenAHandlerWithNoUserThrows(): void
    {
        $admin = (object) ['id' => 2];
        $GLOBALS['USER'] = $admin;

        try {
            $this->handle(new Envelope(new QueuedCommand(), [new ReceivedStamp('async')]), static function (): never {
                throw new RuntimeException('handler failed');
            });
            self::fail('The handler failure must surface.');
        } catch (RuntimeException) {
            self::assertSame($admin, $GLOBALS['USER']);
        }
    }

    #[Test]
    public function aMessageWithNoUserLeavesTheEmptyUserAlone(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];
        $seen = [];

        $this->handle(new Envelope(new QueuedCommand(), [new ReceivedStamp('async')]), static function () use (&$seen): void {
            $seen[] = $GLOBALS['USER']->id;
        });

        self::assertSame([0], $seen);
    }

    #[Test]
    public function aRefusedStampIsUnrecoverable(): void
    {
        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handle($this->received('abc'), static function (): void {});
    }

    #[Test]
    public function aMissingUserIsUnrecoverable(): void
    {
        $GLOBALS['__middag_test_missing_users'] = [5];

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handle($this->received(5), static function (): void {});
    }

    #[Test]
    public function anInactiveUserIsUnrecoverable(): void
    {
        $GLOBALS['__middag_test_inactive_users'] = [5];
        $ran = false;

        try {
            $this->handle($this->received(5), static function () use (&$ran): void {
                $ran = true;
            });
            self::fail('An inactive user must be refused.');
        } catch (UnrecoverableMessageHandlingException) {
            self::assertFalse($ran);
            self::assertSame(0, $GLOBALS['USER']->id);
        }
    }

    #[Test]
    public function aMessageSentUnderLoginAsRunsWithBothNamesAndTheLimit(): void
    {
        $seen = [];
        $envelope = new Envelope(new QueuedCommand(), [new UserContextStamp(5, new Impersonation(2, ['context' => 30])), new ReceivedStamp('async')]);

        $this->handle($envelope, static function () use (&$seen): void {
            $user = $GLOBALS['USER'];
            $seen = [$user->id, $user->realuser, $user->loginascontext->id, isset($_SESSION['REALUSER'])];
        });

        self::assertSame([5, 2, 30, true], $seen);
        self::assertSame(0, $GLOBALS['USER']->id);
        self::assertArrayNotHasKey('REALUSER', $_SESSION);
    }

    /** @param array<string, mixed> $limit */
    #[Test]
    #[DataProvider('limitsThatCannotBeRebuilt')]
    public function aLimitThatCannotBeRebuiltIsUnrecoverable(array $limit): void
    {
        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->handle(new Envelope(new QueuedCommand(), [new UserContextStamp(5, new Impersonation(2, $limit)), new ReceivedStamp('async')]), static function (): void {});
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function limitsThatCannotBeRebuilt(): iterable
    {
        yield 'no context' => [[]];

        yield 'not an id' => [['context' => 'abc']];
    }

    private function received(int|string $user): Envelope
    {
        return new Envelope(new QueuedCommand(), [new UserContextStamp($user), new ReceivedStamp('async')]);
    }

    private function handle(Envelope $envelope, callable $next): void
    {
        $terminal = new class($next) implements MiddlewareInterface {
            /** @param callable(): void $next */
            public function __construct(private $next) {}

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->next)();

                return $envelope;
            }
        };

        // The bus calls the first middleware itself, with a stack whose iterator already sits on it.
        $middleware = new MoodleUserContextMiddleware();
        $middleware->handle($envelope, new StackMiddleware([$middleware, $terminal]));
    }
}
