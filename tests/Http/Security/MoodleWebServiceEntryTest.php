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

use core\session\manager;
use LogicException;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleEntry;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use webservice;
use webservice_access_exception;

/**
 * The web-service token step inside `check()`.
 *
 * `NO_MOODLE_COOKIES` and `WS_SERVER` are constants, so each test runs in its
 * own process and defines the entry it stands for.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
#[CoversClass(MoodleSesskeyVerifier::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoodleWebServiceEntryTest extends SecurityTestCase
{
    #[Test]
    public function aTokenIsACredentialOnlyWithoutMoodleCookies(): void
    {
        // A session entry: the token is never handed to Moodle.
        self::moodleAcceptsTokensOf('shop_api');
        $authenticator = $this->authenticator($this->bearer('tok'), ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertSame(7, $GLOBALS['USER']->id);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertFalse($authenticator->isStateless($this->bearer('tok')));

        \define('NO_MOODLE_COOKIES', true);
        $cookieless = $this->authenticator($this->bearer('tok'), ['shop_api']);

        self::assertTrue($cookieless->check());
        self::assertSame(42, $GLOBALS['USER']->id);
        self::assertSame(['tok'], $GLOBALS['__middag_test_token_seen']);
    }

    #[Test]
    public function onlyADeclaredServiceTokenIsAccepted(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('moodle_mobile_app');

        // None declared: no token is a credential, Moodle is not even asked.
        $none = $this->authenticator($this->bearer('tok'));
        self::assertFalse($none->check());
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);

        // A token of another service is refused.
        $other = $this->authenticator($this->bearer('tok'), ['shop_api']);
        self::assertFalse($other->check());
        self::assertSame(7, $GLOBALS['USER']->id);

        // The declared service is accepted.
        self::moodleAcceptsTokensOf('shop_api');
        self::assertTrue($this->authenticator($this->bearer('tok'), ['shop_api'])->check());
    }

    #[Test]
    public function aRefusedTokenRestoresTheStartingUser(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $start = $GLOBALS['USER'];
        self::moodleAcceptsTokensOf('moodle_mobile_app');

        self::assertFalse($this->authenticator($this->bearer('tok'), ['shop_api'])->check());
        self::assertSame($start, $GLOBALS['USER']);
    }

    #[Test]
    public function aTokenUserWithAForcedPasswordChangeIsRefused(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $start = $GLOBALS['USER'];
        self::moodleAcceptsTokensOf('shop_api');

        foreach (['forcepasswordchangenotice', 'usernotfullysetup', 'sitepolicynotagreed'] as $code) {
            $GLOBALS['__middag_test_require_login_throws'] = new moodle_exception($code);

            self::assertFalse($this->authenticator($this->bearer('tok'), ['shop_api'])->check(), $code);
            self::assertSame($start, $GLOBALS['USER'], $code);
        }

        // The token's user is checked without the second factor.
        unset($GLOBALS['__middag_test_require_login_throws']);
        $GLOBALS['__middag_test_mfa_ready'] = true;
        self::assertTrue($this->authenticator($this->bearer('tok'), ['shop_api'])->check());
    }

    #[Test]
    public function anInvalidOrExpiredTokenIs401NotA500(): void
    {
        \define('NO_MOODLE_COOKIES', true);

        $refusals = [new webservice_access_exception('disabled service'), new webservice_access_exception('bad ip')];

        foreach (['invalidtoken', 'sitemaintenance', 'usernotconfirmed', 'wsaccessusersuspended', 'wsaccessusernologin', 'passwordisexpired'] as $code) {
            $refusals[] = new moodle_exception($code);
        }

        foreach ($refusals as $refusal) {
            webservice::$handler = static function () use ($refusal): never {
                manager::set_user((object) ['id' => 42]);

                throw $refusal;
            };

            $authenticator = $this->authenticator($this->bearer('tok'), ['shop_api']);

            // false is a login refusal: 401 for a client that expects JSON.
            self::assertFalse($authenticator->check(), $refusal->errorcode);
            self::assertSame(7, $GLOBALS['USER']->id);
        }
    }

    #[Test]
    public function anUnexpectedFailureOfTheTokenStepIsNotSwallowed(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $failure = new moodle_exception('dbconnectionfailed');
        webservice::$handler = static function () use ($failure): never {
            throw $failure;
        };

        try {
            $this->authenticator($this->bearer('tok'), ['shop_api'])->check();
            self::fail('The failure of the token step was swallowed.');
        } catch (moodle_exception $moodleexception) {
            self::assertSame($failure, $moodleexception);
        }
    }

    #[Test]
    public function aCookielessRequestWithoutATokenFollowsRule9(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = Request::create('/file');
        $authenticator = $this->authenticator($request, ['shop_api']);

        // The $USER that Moodle set is checked; no token is asked for.
        self::assertTrue($authenticator->check());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertFalse($authenticator->isStateless($request));

        // No second factor on a cookieless entry.
        $GLOBALS['__middag_test_mfa_ready'] = true;
        self::assertTrue($this->authenticator(Request::create('/file'))->check());
    }

    #[Test]
    public function aSubRequestSharesTheMainRequestState(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $stack = new RequestStack();
        $main = $this->bearer('tok');
        $authenticator = $this->authenticator($main, ['shop_api'], stack: $stack);

        self::assertTrue($authenticator->check());
        $sub = Request::create('/sub', 'POST');
        $stack->push($sub);

        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->isStateless($sub));
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function aTokenIsNotAuthenticatedAgainOnASubRequest(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $stack = new RequestStack();
        $authenticator = $this->authenticator($this->bearer('main'), ['shop_api'], stack: $stack);

        self::assertTrue($authenticator->check());
        $stack->push($this->bearer('other'));
        self::assertTrue($authenticator->check());

        self::assertSame(['main'], $GLOBALS['__middag_test_token_seen']);
    }

    #[Test]
    public function theStartingUserAndSessionAreRestoredInFinally(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $user = $GLOBALS['USER'];
        $session = $GLOBALS['SESSION'];
        $session->marker = 'start';
        self::moodleAcceptsTokensOf('shop_api');

        // A failure thrown after set_user(), as Moodle does for a suspended user.
        webservice::$handler = static function (): never {
            manager::set_user((object) ['id' => 42]);
            $GLOBALS['SESSION'] = new stdClass();

            throw new RuntimeException('unexpected');
        };

        try {
            $this->authenticator($this->bearer('tok'), ['shop_api'])->check();
            self::fail('The failure was swallowed.');
        } catch (RuntimeException) {
        }

        self::assertSame($user, $GLOBALS['USER']);
        self::assertSame($session, $GLOBALS['SESSION']);

        // The same after a refusal of the login check of the token's user.
        self::moodleAcceptsTokensOf('shop_api');
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        self::assertFalse($this->authenticator($this->bearer('tok'), ['shop_api'])->check());
        self::assertSame($user, $GLOBALS['USER']);
        self::assertSame($session, $GLOBALS['SESSION']);
    }

    #[Test]
    public function theEntryIsNotAMoodleProtocol(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $GLOBALS['CFG']->webserviceprotocols = '';
        $GLOBALS['__middag_test_has_capability'] = false;
        self::moodleAcceptsTokensOf('shop_api');

        // No protocol enabled and no webservice/<protocol>:use capability: the
        // plugin's service list is the control.
        self::assertTrue($this->authenticator($this->bearer('tok'), ['shop_api'])->check());
        self::assertArrayNotHasKey('__middag_test_capabilities_asked', $GLOBALS);
    }

    #[Test]
    public function anExternalFunctionUnderWsServerIsNotAuthenticatedTwice(): void
    {
        \define('WS_SERVER', true);
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $GLOBALS['__middag_test_mfa_ready'] = true;
        $request = $this->bearer('tok', 'POST');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertSame(7, $GLOBALS['USER']->id);
        self::assertTrue($authenticator->isStateless($request));
    }

    #[Test]
    public function aSessionRequestIgnoresAnAuthorizationHeader(): void
    {
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->bearer('junk', 'POST');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertFalse($authenticator->isStateless($request));
        // Not exempt from CSRF: a POST without the sesskey is refused.
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function onlyAnAcceptedTokenMakesTheRequestStateless(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');

        $accepted = $this->bearer('tok', 'POST');
        $authenticator = $this->authenticator($accepted, ['shop_api']);
        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->isStateless($accepted));

        self::moodleAcceptsTokensOf('other');
        $refused = $this->bearer('tok', 'POST');
        $authenticator = $this->authenticator($refused, ['shop_api']);
        self::assertFalse($authenticator->check());
        self::assertFalse($authenticator->isStateless($refused));

        $tokenless = Request::create('/', 'POST');
        $authenticator = $this->authenticator($tokenless, ['shop_api']);
        self::assertTrue($authenticator->check());
        self::assertFalse($authenticator->isStateless($tokenless));
    }

    #[Test]
    public function aPresetAttributeOnAPublicRouteDoesNotSkipTheSesskey(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $request = $this->bearer('tok', 'POST');
        foreach (['_stateless', 'stateless', '_middag_stateless', 'authenticatedByToken', CsrfTokenShareListener::REQUEST_ATTRIBUTE] as $attribute) {
            $request->attributes->set($attribute, true);
        }

        // A public route never runs check(): nothing makes it stateless.
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertFalse($authenticator->isStateless($request));
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aSecondCheckKeepsTheStatelessState(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->bearer('tok', 'POST');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->isStateless($request));
        self::assertCount(1, $GLOBALS['__middag_test_token_seen']);
    }

    #[Test]
    public function aRefusedTokenIsAuthenticatedOnceAcrossChecks(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('moodle_mobile_app');
        $authenticator = $this->authenticator($this->bearer('tok'), ['shop_api']);

        self::assertFalse($authenticator->check());
        self::assertFalse($authenticator->check());
        self::assertNull($authenticator->id());
        self::assertSame(['tok'], $GLOBALS['__middag_test_token_seen']);
    }

    #[Test]
    public function anotherUserOnTheSameRequestComputesTheAnswerAgain(): void
    {
        $authenticator = $this->authenticator($this->bearer('tok'), ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);

        // The session user changes inside the same main request.
        manager::set_user((object) ['id' => 0]);
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        self::assertFalse($authenticator->check());
        self::assertSame(2, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function theStatelessStateDoesNotCarryOverToAnotherUser(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->bearer('tok', 'POST');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->isStateless($request));

        manager::set_user((object) ['id' => 9]);

        self::assertFalse($authenticator->isStateless($request));
        // The CSRF exemption went with the token user: no sesskey, refused.
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aSessionRequestIsNeverStateless(): void
    {
        foreach (['GET', 'POST'] as $method) {
            $request = $this->bearer('tok', $method);
            $request->query->set('wstoken', 'tok');
            $authenticator = $this->authenticator($request, ['shop_api']);

            self::assertTrue($authenticator->check());
            self::assertFalse($authenticator->isStateless($request), $method);
        }
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('tokensInTheAddress')]
    public function aTokenInTheAddressIsRefused(mixed $inAddress, array $headers): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = Request::create('/api/orders');
        $request->query->set('wstoken', $inAddress);
        $request->headers->add($headers);
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertFalse($authenticator->check(), 'not even the user Moodle set is taken');
        self::assertNull($authenticator->id());
        self::assertFalse($authenticator->isStateless($request));
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS, 'Moodle never receives it');
        self::assertSame(7, $GLOBALS['USER']->id);
    }

    /**
     * @return iterable<string, array{mixed, array<string, string>}>
     */
    public static function tokensInTheAddress(): iterable
    {
        yield 'alone' => ['tok', []];

        yield 'as a list' => [['tok'], []];

        yield 'with one in our header' => ['tok', [MoodleAuthenticator::TOKEN_HEADER => 'tok']];

        yield 'with one in Authorization' => ['tok', ['Authorization' => 'Bearer tok']];
    }

    #[Test]
    public function anEmptyParameterIsNoToken(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->ownHeader('tok');
        $request->query->set('wstoken', '');

        self::assertTrue($this->authenticator($request, ['shop_api'])->check());
    }

    #[Test]
    public function aSessionIgnoresATokenInTheAddress(): void
    {
        self::moodleAcceptsTokensOf('shop_api');
        $request = Request::create('/api/orders', 'POST');
        $request->query->set('wstoken', 'tok');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertSame(7, $GLOBALS['USER']->id);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aMoodle53RouteWithoutCookiesIsACookielessEntry(): void
    {
        // Moodle 5.3 turns cookies off through the session manager, with no
        // constant, and starts no session.
        self::moodleAcceptsTokensOf('shop_api');
        $GLOBALS['__middag_test_cookies_supported'] = false;
        $GLOBALS['__middag_test_session_active'] = false;
        $request = $this->ownHeader('tok');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue(MoodleEntry::isCookieless());
        self::assertTrue($authenticator->check());
        self::assertSame(42, $GLOBALS['USER']->id);
        self::assertSame(['tok'], $GLOBALS['__middag_test_token_seen']);
        self::assertTrue($authenticator->isStateless($request));
    }

    #[Test]
    public function aSessionAlreadyRunningIsNeverCookieless(): void
    {
        // Cookies turned off after the session started: a token must not land in it.
        self::moodleAcceptsTokensOf('shop_api');
        $GLOBALS['__middag_test_cookies_supported'] = false;
        $GLOBALS['__middag_test_session_active'] = true;
        $request = $this->ownHeader('tok');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertFalse(MoodleEntry::isCookieless());
        $authenticator->check();
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertFalse($authenticator->isStateless($request));
    }

    #[Test]
    public function aRefusedOwnTokenLeavesTheUserMoodleLoggedInByItsApiKeyUnauthenticated(): void
    {
        // Moodle 5.3 logged user 7 in from its own API key; MIDDAG's token is refused.
        $GLOBALS['__middag_test_cookies_supported'] = false;
        $GLOBALS['__middag_test_session_active'] = false;
        $start = $GLOBALS['USER'];
        self::moodleAcceptsTokensOf('moodle_mobile_app');
        $request = $this->ownHeader('tok', 'POST');
        $request->headers->set('Authorization', 'Bearer moodle-api-key');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertFalse($authenticator->check());
        self::assertSame($start, $GLOBALS['USER']);
        self::assertFalse($authenticator->isStateless($request));
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aRouteWithCookiesIsASessionEntry(): void
    {
        $GLOBALS['__middag_test_cookies_supported'] = true;

        self::assertFalse(MoodleEntry::isCookieless());
    }

    #[Test]
    public function theOwnTokenHeaderIsReadOnAnEntryWithoutCookies(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->ownHeader('tok');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertSame(['tok'], $GLOBALS['__middag_test_token_seen']);
        self::assertTrue($authenticator->isStateless($request));
    }

    #[Test]
    public function theOwnTokenHeaderWinsOverAnAuthorizationHeader(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->ownHeader('tok');
        $request->headers->set('Authorization', 'Bearer moodle-api-key');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertSame(['tok'], $GLOBALS['__middag_test_token_seen']);
    }

    #[Test]
    public function aSessionEntryIgnoresTheOwnTokenHeader(): void
    {
        self::moodleAcceptsTokensOf('shop_api');
        $request = $this->ownHeader('tok', 'POST');
        $authenticator = $this->authenticator($request, ['shop_api']);

        self::assertTrue($authenticator->check());
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertFalse($authenticator->isStateless($request));
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function anEmptyRequestStackThrows(): void
    {
        $authenticator = new MoodleAuthenticator(new RequestStack(), ['shop_api']);

        $this->expectException(LogicException::class);
        $authenticator->check();
    }

    private function bearer(string $token, string $method = 'GET'): Request
    {
        $request = Request::create('/api/orders', $method);
        $request->headers->set('Authorization', 'Bearer ' . $token);

        return $request;
    }

    private function ownHeader(string $token, string $method = 'GET'): Request
    {
        $request = Request::create('/api/orders', $method);
        $request->headers->set(MoodleAuthenticator::TOKEN_HEADER, $token);

        return $request;
    }
}
