<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use Middag\Framework\Http\Security\AbstractCsrfTokenVerifier;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;

/**
 * The sesskey verifier: safe methods, the candidates, the constant-time
 * comparison against the session's sesskey, the same-origin check of the
 * framework and the stateless case.
 *
 * @internal
 */
#[CoversClass(MoodleSesskeyVerifier::class)]
final class MoodleSesskeyVerifierTest extends SecurityTestCase
{
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aStatelessRequestNeedsNoSesskey(): void
    {
        $request = $this->post();
        $authenticator = $this->statelessFor($request);
        $GLOBALS['__middag_test_sesskey'] = false;

        self::assertTrue($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($request, 'middag'));
    }

    #[Test]
    #[IgnoreDeprecations]
    public function safeMethodsAreExemptAndAnOverriddenPostIsNot(): void
    {
        $verifier = $this->verifier(Request::create('/'));

        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            self::assertTrue($verifier->isRequestValid(Request::create('https://moodle.example/x', $method), 'middag'), $method);
        }

        $overridden = $this->post();
        $overridden->headers->set('X-HTTP-Method-Override', 'GET');
        self::assertFalse($verifier->isRequestValid($overridden, 'middag'));
    }

    #[Test]
    public function candidatesAndConstantTimeComparison(): void
    {
        $verifier = $this->verifier(Request::create('/'));

        $sources = [
            'X-CSRF-Token' => static fn (Request $request) => $request->headers->set('X-CSRF-Token', 'sesskey000'),
            'X-XSRF-TOKEN' => static fn (Request $request) => $request->headers->set('X-XSRF-TOKEN', 'sesskey000'),
            '_token' => static fn (Request $request) => $request->request->set('_token', 'sesskey000'),
            'sesskey query' => static fn (Request $request) => $request->query->set('sesskey', 'sesskey000'),
            'sesskey payload' => static fn (Request $request) => $request->request->set('sesskey', 'sesskey000'),
        ];

        foreach ($sources as $source => $sign) {
            $request = $this->post();
            $sign($request);
            self::assertTrue($verifier->isRequestValid($request, 'middag'), $source);
        }

        $json = Request::create('https://moodle.example/x', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"sesskey":"sesskey000"}');
        self::assertTrue($verifier->isRequestValid($json, 'middag'), 'sesskey in a JSON body');

        $wrong = $this->post();
        $wrong->headers->set('X-CSRF-Token', 'sesskey001');
        self::assertFalse($verifier->isRequestValid($wrong, 'middag'));

        $empty = $this->post();
        $empty->headers->set('X-CSRF-Token', '');
        self::assertFalse($verifier->isRequestValid($empty, 'middag'));

        // An empty sesskey never validates, not even an empty candidate.
        $GLOBALS['__middag_test_sesskey'] = '';
        $request = $this->post();
        $request->request->set('sesskey', '');
        self::assertFalse($verifier->isRequestValid($request, 'middag'));

        // The comparison is hash_equals(), never ===.
        $source = $this->body(new ReflectionMethod(MoodleSesskeyVerifier::class, 'isTokenValid'));
        self::assertStringContainsString('hash_equals(', $source);
        self::assertStringNotContainsString('===', $source);
    }

    #[Test]
    public function theTokenIdDoesNotChangeTheSesskeyCheck(): void
    {
        // From framework 2.0.0-rc.15 the default token id is the component name.
        $verifier = $this->verifier(Request::create('/'));

        foreach (['local_test', 'mod_x', 'middag', 'custom-form'] as $tokenId) {
            $request = $this->post();
            $request->request->set('sesskey', 'sesskey000');
            self::assertTrue($verifier->isRequestValid($request, $tokenId), $tokenId);
            self::assertSame('sesskey000', $verifier->getToken($request, $tokenId), $tokenId);

            $wrong = $this->post();
            $wrong->request->set('sesskey', 'sesskey001');
            self::assertFalse($verifier->isRequestValid($wrong, $tokenId), $tokenId);
        }
    }

    #[Test]
    public function aSesskeyWithExtraCharactersIsRefused(): void
    {
        $verifier = $this->verifier(Request::create('/'));

        foreach (['xsesskey000', 'sesskey000x', 'sesskey00', 'esskey000', 'sesskey000 '] as $candidate) {
            foreach (['sesskey', '_token'] as $field) {
                $request = $this->post();
                $request->request->set($field, $candidate);
                self::assertFalse($verifier->isRequestValid($request, 'middag'), $field . ': ' . $candidate);
            }
        }
    }

    #[Test]
    public function ignoresesskeyIsNotHonoured(): void
    {
        $GLOBALS['USER']->ignoresesskey = true;

        self::assertFalse($this->verifier(Request::create('/'))->isRequestValid($this->post(), 'middag'));
    }

    #[Test]
    public function anAnonymousSessionValidatesWithItsSesskey(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 0];
        $GLOBALS['__middag_test_sesskey'] = 'anon123456';
        $request = $this->post();
        $request->request->set('sesskey', 'anon123456');

        self::assertTrue($this->verifier(Request::create('/'))->isRequestValid($request, 'middag'));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anEntryWithoutASessionNeverValidates(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $verifier = $this->verifier(Request::create('/'));
        $request = $this->post();
        $request->request->set('sesskey', 'sesskey000');

        self::assertSame('', $verifier->getToken($request, 'middag'));
        self::assertFalse($verifier->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aSameOriginPostBehindAReverseProxyIsAccepted(): void
    {
        $GLOBALS['CFG']->reverseproxy = true;
        // The proxy forwards to the internal name; the entry gives the request
        // the origin of wwwroot.
        $request = Request::create('http://moodle-internal:8080/local/shop/index.php/orders', 'POST');
        RequestOrigin::apply($request);
        $request->headers->set('Origin', 'https://moodle.example');
        $request->request->set('sesskey', 'sesskey000');

        try {
            self::assertTrue($this->verifier(Request::create('/'))->isRequestValid($request, 'middag'));
        } finally {
            unset($GLOBALS['CFG']->reverseproxy);
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theStatelessHookRunsOnlyWithTheSessionClosedAndAmbientCredentialsPassTheOriginCheckFirst(): void
    {
        $request = $this->post();
        $authenticator = $this->statelessFor($request);

        // Same origin, the host session closed: the hook accepts without a token.
        self::assertTrue($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($request, 'middag'));

        // A cross-site stateless request is accepted: its token is never sent by
        // the browser on its own, so a cross-origin page cannot forge it.
        $crossSite = $this->post();
        $crossSite->headers->set('Origin', 'https://evil.example');
        self::assertTrue($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($crossSite, 'middag'));

        // The same with the token in an explicit Authorization: Bearer header:
        // the browser never sends a Bearer credential on its own, so it is no
        // ambient credential and does not put the request on the origin check.
        $bearer = $this->post();
        $bearer->headers->set('Origin', 'https://evil.example');
        $bearer->headers->set('Authorization', 'Bearer 0123456789abcdef0123456789abcdef');
        self::assertTrue($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($bearer, 'middag'), 'Bearer');

        // With a credential the browser does send on its own (HTTP Basic, or one
        // the server filled in), the origin check runs first and refuses.
        $basic = $this->post();
        $basic->headers->set('Origin', 'https://evil.example');
        $basic->headers->set('Authorization', 'Basic dXNlcjpwYXNz');
        self::assertFalse($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($basic, 'middag'));

        $remoteUser = $this->post();
        $remoteUser->headers->set('Origin', 'https://evil.example');
        $remoteUser->server->set('REMOTE_USER', 'student01');
        self::assertFalse($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($remoteUser, 'middag'));

        // The same credentials after an internal redirect, a verified client
        // certificate, and a credential the server left in $_SERVER only.
        foreach (['REDIRECT_REMOTE_USER' => 'student01', 'SSL_CLIENT_VERIFY' => 'SUCCESS', 'REDIRECT_SSL_CLIENT_VERIFY' => 'SUCCESS'] as $name => $value) {
            $ambient = $this->post();
            $ambient->headers->set('Origin', 'https://evil.example');
            $ambient->server->set($name, $value);
            self::assertFalse($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($ambient, 'middag'), $name);
        }

        $_SERVER['REMOTE_USER'] = 'student01';

        try {
            self::assertFalse($this->withHostSession(new MoodleSesskeyVerifier($authenticator), false)->isRequestValid($crossSite, 'middag'), '$_SERVER');
        } finally {
            unset($_SERVER['REMOTE_USER']);
        }

        // With the host session open the hook is never consulted: the token decides.
        self::assertFalse($this->withHostSession(new MoodleSesskeyVerifier($authenticator), true)->isRequestValid($request, 'middag'));

        // Without the storage the hook stays closed.
        self::assertFalse((new MoodleSesskeyVerifier($authenticator))->isRequestValid($request, 'middag'));

        // The framework's method is final and the verifier extends the framework base.
        self::assertTrue((new ReflectionMethod(AbstractCsrfTokenVerifier::class, 'isRequestValid'))->isFinal());
        self::assertTrue((new ReflectionClass(MoodleSesskeyVerifier::class))->isSubclassOf(AbstractCsrfTokenVerifier::class));
    }

    #[Test]
    public function aRequestThatIsNotStatelessGetsNullFromTheHookAndTheTokenDecides(): void
    {
        $request = $this->post();
        $verifier = $this->withHostSession($this->verifier(Request::create('/')), false);
        self::assertFalse($verifier->isRequestValid($request, 'middag'));

        $signed = $this->post();
        $signed->request->set('sesskey', 'sesskey000');
        self::assertTrue($verifier->isRequestValid($signed, 'middag'));
    }

    #[Test]
    public function aCrossSiteRequestWithAValidSesskeyIsRefused(): void
    {
        $verifier = $this->verifier(Request::create('/'));

        $origin = $this->post();
        $origin->headers->set('Origin', 'https://evil.example');
        $origin->headers->set('X-CSRF-Token', 'sesskey000');
        self::assertFalse($verifier->isRequestValid($origin, 'middag'));

        $fetch = $this->post();
        $fetch->headers->set('Sec-Fetch-Site', 'cross-site');
        $fetch->request->set('sesskey', 'sesskey000');
        self::assertFalse($verifier->isRequestValid($fetch, 'middag'));
    }

    #[Test]
    public function anAutomaticXsrfHeaderDoesNotMaskTheSesskeyField(): void
    {
        $request = $this->post();
        $request->headers->set('X-XSRF-TOKEN', 'stale-cookie-value');
        $request->request->set('sesskey', 'sesskey000');

        self::assertTrue($this->verifier(Request::create('/'))->isRequestValid($request, 'middag'));
    }

    #[Test]
    public function aSameOriginRequestWithoutATokenIsRefused(): void
    {
        $request = $this->post();
        $request->headers->set('Origin', 'https://moodle.example');

        self::assertFalse($this->verifier(Request::create('/'))->isRequestValid($request, 'middag'));
    }

    private function withHostSession(MoodleSesskeyVerifier $verifier, bool $active): MoodleSesskeyVerifier
    {
        $storage = $this->createStub(HostSessionStorage::class);
        $storage->method('hostSessionActive')->willReturn($active);
        $verifier->useHostSession($storage);

        return $verifier;
    }

    private function verifier(Request $main): MoodleSesskeyVerifier
    {
        return new MoodleSesskeyVerifier($this->authenticator($main));
    }

    /**
     * An authenticator that ran `check()` for `$request` on Moodle's
     * web-service server, so the request is stateless. The test runs in its
     * own process: `WS_SERVER` is a constant.
     */
    private function statelessFor(Request $request): MoodleAuthenticator
    {
        if (!\defined('WS_SERVER')) {
            \define('WS_SERVER', true);
        }

        $authenticator = $this->authenticator($request);
        self::assertTrue($authenticator->check());
        self::assertTrue($authenticator->isStateless($request));

        return $authenticator;
    }

    private function post(): Request
    {
        return Request::create('https://moodle.example/local/shop/index.php/orders', 'POST');
    }

    private function body(ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];

        return implode('', \array_slice($lines, (int) $method->getStartLine() - 1, (int) $method->getEndLine() - (int) $method->getStartLine() + 1));
    }
}
