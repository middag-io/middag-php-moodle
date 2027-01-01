<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use core\exception\coding_exception;
use core\exception\require_login_exception;
use dml_exception;
use LogicException;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The login strategy on a session entry: Moodle's check at system context with
 * the redirect prevented, guest refused, the closed list of refusals, the
 * pending step, the answer kept per main request.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
final class MoodleAuthenticatorTest extends SecurityTestCase
{
    #[Test]
    public function endAllSessionsEndsMoodlesSessionsOfThatUser(): void
    {
        (new ReflectionClass(MoodleAuthenticator::class))->newInstanceWithoutConstructor()->endAllSessions('7');

        self::assertSame([7, null], $GLOBALS['__middag_test_destroyed_sessions']);
    }

    #[Test]
    public function theGuestUserIsNotAuthenticated(): void
    {
        $GLOBALS['__middag_test_isguest'] = true;
        $GLOBALS['USER'] = (object) ['id' => 1, 'username' => 'guest'];

        $authenticator = $this->authenticator(Request::create('/'));

        // require_login() lets a logged-in guest through when no course is
        // given; the strategy still refuses the guest.
        self::assertFalse($authenticator->check());
        self::assertNull($authenticator->id());
        self::assertNull($authenticator->user());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function checkRunsRequireLoginAtSystemContextWithoutRedirect(): void
    {
        $authenticator = $this->authenticator(Request::create('/'));

        self::assertTrue($authenticator->check());
        // No course, no guest auto-login, no cm, no wantsurl, redirect prevented.
        self::assertSame([null, false, null, false, true], $GLOBALS['__middag_test_require_login']);

        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $refused = $this->authenticator(Request::create('/'));

        self::assertFalse($refused->check());
        self::assertArrayNotHasKey('__middag_test_require_login_redirected', $GLOBALS);
    }

    #[Test]
    #[DataProvider('refusalCodes')]
    public function aMoodleExceptionOfRequireLoginIsFalse(string $code): void
    {
        $GLOBALS['__middag_test_require_login_throws'] = new moodle_exception($code);

        self::assertFalse($this->authenticator(Request::create('/'))->check());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusalCodes(): iterable
    {
        foreach (['forcepasswordchangenotice', 'nopasswordchangeforced', 'usernotfullysetup', 'sitepolicynotagreed', 'loginasonecourse'] as $code) {
            yield $code => [$code];
        }
    }

    #[Test]
    public function aListedMoodleExceptionIsFalse(): void
    {
        // require_login_exception itself, and each code of the closed list.
        $GLOBALS['__middag_test_require_login_throws'] = new require_login_exception('requireloginerror');
        self::assertFalse($this->authenticator(Request::create('/'))->check());

        foreach (self::refusalCodes() as [$code]) {
            $GLOBALS['__middag_test_require_login_throws'] = new moodle_exception($code);
            self::assertFalse($this->authenticator(Request::create('/'))->check(), $code);
        }
    }

    #[Test]
    public function anUnexpectedMoodleExceptionIsNotSwallowed(): void
    {
        foreach ([new dml_exception('dbconnectionfailed'), new coding_exception('broken'), new moodle_exception('somethingelse')] as $failure) {
            $GLOBALS['__middag_test_require_login_throws'] = $failure;

            try {
                $this->authenticator(Request::create('/'))->check();
                self::fail(sprintf('The %s of require_login() was swallowed.', $failure::class));
            } catch (moodle_exception $moodleException) {
                self::assertSame($failure, $moodleException);
            }
        }
    }

    #[Test]
    public function checkIsComputedOncePerRequest(): void
    {
        $stack = new RequestStack();
        $main = Request::create('/');
        $authenticator = $this->authenticator($main, stack: $stack);

        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->check());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);

        // A sub-request shares the answer of the main request.
        $stack->push(Request::create('/sub'));
        self::assertTrue($authenticator->check());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
        $stack->pop();
        $stack->pop();

        // Another main request computes again.
        $stack->push(Request::create('/other'));
        self::assertTrue($authenticator->check());
        self::assertSame(2, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function aCourseBoundLoginAsIsRefusedAtSystemContext(): void
    {
        $GLOBALS['USER']->realuser = 2;
        $GLOBALS['USER']->loginascontext = (object) ['id' => 20, 'contextlevel' => 50, 'instanceid' => 4, 'path' => '/1/3/20'];

        $authenticator = $this->authenticator(Request::create('/'));

        // Moodle's require_login() passed (no course is given); the adapter
        // refuses with Moodle's own loginasonecourse step.
        self::assertFalse($authenticator->check());
        self::assertNull($authenticator->id());
        self::assertSame('https://moodle.example/course/view.php?id=4', $authenticator->loginPath());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
    }

    /**
     * @param array<string, int|string> $context
     */
    #[Test]
    #[DataProvider('loginAsBelowTheSystem')]
    public function aLoginAsBelowTheSystemIsRefusedAtSystemContext(array $context): void
    {
        $GLOBALS['USER']->realuser = 2;
        $GLOBALS['USER']->loginascontext = (object) $context;

        $authenticator = $this->authenticator(Request::create('/'));

        // A "login as" a third party bound to a category, a module or a user.
        self::assertFalse($authenticator->check());
        self::assertNull($authenticator->id());
        self::assertStringNotContainsString('/course/view.php', $authenticator->loginPath());
    }

    /**
     * @return iterable<string, array{array<string, int|string>}>
     */
    public static function loginAsBelowTheSystem(): iterable
    {
        yield 'category' => [['id' => 3, 'contextlevel' => 40, 'instanceid' => 2, 'path' => '/1/3']];

        yield 'module' => [['id' => 21, 'contextlevel' => 70, 'instanceid' => 9, 'path' => '/1/3/20/21']];

        yield 'user' => [['id' => 30, 'contextlevel' => 30, 'instanceid' => 5, 'path' => '/1/30']];
    }

    #[Test]
    public function aSiteLevelLoginAsIsAuthenticated(): void
    {
        $GLOBALS['USER']->realuser = 2;
        $GLOBALS['USER']->loginascontext = (object) ['id' => 1, 'contextlevel' => 10, 'instanceid' => 0, 'path' => '/1'];

        $authenticator = $this->authenticator(Request::create('/'));

        self::assertTrue($authenticator->check());
        self::assertSame(7, $authenticator->id());
    }

    #[Test]
    #[DataProvider('unreadableLoginAsContexts')]
    public function aLoginAsWithoutAReadableContextIsRefused(mixed $context): void
    {
        $GLOBALS['USER']->realuser = 2;
        $GLOBALS['USER']->loginascontext = $context;

        if ($context === 'absent') {
            unset($GLOBALS['USER']->loginascontext);
        }

        $authenticator = $this->authenticator(Request::create('/'));

        self::assertFalse($authenticator->check());
        self::assertNull($authenticator->id());
        self::assertSame('https://moodle.test/login/index.php', $authenticator->loginPath());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadableLoginAsContexts(): iterable
    {
        yield 'absent' => ['absent'];

        yield 'null' => [null];

        yield 'not an object' => [50];

        yield 'no level' => [(object) ['id' => 20, 'path' => '/1/3/20']];
    }

    #[Test]
    public function aCourseContextOutsideALoginAsSessionIsIgnored(): void
    {
        // Not a "login as" session: a stale context field decides nothing.
        unset($GLOBALS['USER']->realuser);
        $GLOBALS['USER']->loginascontext = (object) ['id' => 20, 'contextlevel' => 50, 'instanceid' => 4, 'path' => '/1/3/20'];

        self::assertTrue($this->authenticator(Request::create('/'))->check());
    }

    #[Test]
    public function loginPathIsThePendingStep(): void
    {
        $steps = [
            'forcepasswordchangenotice' => [new moodle_exception('forcepasswordchangenotice'), 'https://moodle.example/login/change_password.php'],
            'usernotfullysetup' => [new moodle_exception('usernotfullysetup'), 'https://moodle.example/user/edit.php?id=7'],
            'sitepolicynotagreed' => [new moodle_exception('sitepolicynotagreed', 'error', '', 'https://moodle.example/user/policy.php'), 'https://moodle.example/user/policy.php'],
            'loginasonecourse' => [new moodle_exception('loginasonecourse', '', 'https://moodle.example/course/view.php?id=4'), 'https://moodle.example/course/view.php?id=4'],
        ];

        foreach ($steps as $code => [$refusal, $expected]) {
            $GLOBALS['__middag_test_require_login_throws'] = $refusal;
            $authenticator = $this->authenticator(Request::create('/'));

            self::assertFalse($authenticator->check(), $code);
            self::assertSame($expected, $authenticator->loginPath(), $code);
        }

        // The auth plugin's own change-password page wins.
        $GLOBALS['__middag_test_change_password_url'] = 'https://idp.example/password';
        $GLOBALS['__middag_test_require_login_throws'] = new moodle_exception('forcepasswordchangenotice');
        $authenticator = $this->authenticator(Request::create('/'));
        $authenticator->check();
        self::assertSame('https://idp.example/password', $authenticator->loginPath());

        // A pending second factor sends the user to tool_mfa.
        unset($GLOBALS['__middag_test_require_login_throws']);
        $GLOBALS['__middag_test_mfa_ready'] = true;
        $authenticator = $this->authenticator(Request::create('/'));
        self::assertFalse($authenticator->check());
        self::assertSame('https://moodle.example/admin/tool/mfa/auth.php', $authenticator->loginPath());

        // Passed second factor: authenticated.
        $GLOBALS['SESSION']->tool_mfa_authenticated = true;
        self::assertTrue($this->authenticator(Request::create('/'))->check());

        // Not logged in: Moodle's login page.
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $authenticator = $this->authenticator(Request::create('/'));
        $authenticator->check();
        self::assertSame('https://moodle.test/login/index.php', $authenticator->loginPath());
    }

    #[Test]
    public function idAndUserFollowThePort(): void
    {
        $authenticator = $this->authenticator(Request::create('/'));

        self::assertSame(7, $authenticator->id());
        $user = $authenticator->user();
        self::assertIsArray($user);
        self::assertSame(7, $user['id']);
        self::assertSame('u7', $user['username']);
        self::assertArrayNotHasKey('password', $user);
        self::assertArrayNotHasKey('secret', $user);

        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $refused = $this->authenticator(Request::create('/'));
        self::assertNull($refused->id());
        self::assertNull($refused->user());
    }

    #[Test]
    public function loginAndLogoutBelongToMoodle(): void
    {
        $authenticator = $this->authenticator(Request::create('/'));

        try {
            $authenticator->login(7);
            self::fail('login() changed the Moodle session.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('login page', $logicException->getMessage());
        }

        $this->expectException(LogicException::class);
        $authenticator->logout();
    }
}
