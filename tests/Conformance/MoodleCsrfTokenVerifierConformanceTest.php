<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Middag\Framework\Http\Security\Conformance\CsrfTokenVerifierConformanceTestCase;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use webservice;

/**
 * The framework's CSRF verifier kit on the Moodle sesskey verifier. Moodle
 * keeps one sesskey per session, so the token id is not honoured.
 *
 * The verifier has a stateless hook, and Moodle keeps the session per entry:
 * a token is a credential only on a cookieless entry (`NO_MOODLE_COOKIES`),
 * which never reads the session cookie and holds no sesskey. Each test runs
 * in its own process: the kit's stateless-hook cases as a cookieless entry,
 * its sesskey cases as a session entry. The token goes through the production path, the
 * authenticator's `markEntry()` and `check()` over Moodle's `webservice`
 * (stubbed by the unit bootstrap), and the host session is the production
 * `MoodleSessionStorage`, given to the verifier as the container wiring does.
 *
 * @internal
 */
#[CoversClass(MoodleSesskeyVerifier::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoodleCsrfTokenVerifierConformanceTest extends CsrfTokenVerifierConformanceTestCase
{
    private const string SESSKEY = 'k3yOfThisSession';

    /** The plugin's web-service service, whose tokens the authenticator accepts. */
    private const string SERVICE = 'local_example_service';

    /** The cookie's user, and the user of the other credential. */
    private const int VICTIM = 7;

    private const int OTHER_USER = 99;

    /** The kit's cases about the stateless hook: they run on the cookieless entry. */
    private const array COOKIELESS_CASES = [
        'aCookieSessionKeepsTheStatelessHookClosed',
        'aValidCredentialOfAnotherUserWithTheVictimsCookieIsRefused',
        'anAmbientCredentialKeepsAStatelessRequestOnTheOriginCheck',
    ];

    private ?RequestStack $requests = null;

    private ?MoodleAuthenticator $authenticator = null;

    private ?MoodleSesskeyVerifier $verifier = null;

    private mixed $savedUser = null;

    private mixed $savedCfg = null;

    protected function setUp(): void
    {
        $this->savedUser = $GLOBALS['USER'] ?? null;
        $this->savedCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['USER'] = (object) ['id' => 7];
        $GLOBALS['CFG'] = ($GLOBALS['CFG'] ?? null) instanceof stdClass ? $GLOBALS['CFG'] : new stdClass();
        $GLOBALS['CFG']->wwwroot = 'https://app.example.test';
        $GLOBALS['__middag_test_sesskey'] = self::SESSKEY;
        $GLOBALS['CFG']->sessioncookie = '';

        // The kit's token cases run as a cookieless entry, where a token is a
        // credential and no sesskey exists; its sesskey cases run as a session
        // entry, where a token is never read.
        if (\in_array($this->name(), self::COOKIELESS_CASES, true) && !\defined('NO_MOODLE_COOKIES')) {
            \define('NO_MOODLE_COOKIES', true);
        }

        // Moodle's token check: a token of the plugin's service names its user.
        webservice::$handler = static function (string $token): array {
            $user = match ($token) {
                'tokenOfTheVictim' => self::VICTIM,
                'tokenOfAnotherUser' => self::OTHER_USER,
                default => throw new moodle_exception('invalidtoken'),
            };
            $GLOBALS['USER'] = (object) ['id' => $user];

            return ['user' => $GLOBALS['USER'], 'service' => (object) ['shortname' => self::SERVICE]];
        };
    }

    protected function tearDown(): void
    {
        webservice::$handler = null;
        unset($GLOBALS['__middag_test_sesskey']);
        $GLOBALS['USER'] = $this->savedUser;
        $GLOBALS['CFG'] = $this->savedCfg;
    }

    protected function verifier(): CsrfTokenVerifierInterface
    {
        return $this->verifier ??= $this->build();
    }

    protected function sign(Request $request, string $tokenId): void
    {
        $request->request->set('sesskey', self::SESSKEY);
    }

    protected function signWith(Request $request, string $token): void
    {
        $request->request->set('sesskey', $token);
    }

    protected function honoursTokenId(): bool
    {
        return false;
    }

    /**
     * The verifier of another Moodle session: its sesskey is in force while
     * it answers, as it would be in that session's request.
     */
    protected function anotherSessionVerifier(): CsrfTokenVerifierInterface
    {
        $inner = $this->build();

        return new readonly class($inner) implements CsrfTokenVerifierInterface {
            public function __construct(private MoodleSesskeyVerifier $inner) {}

            public function getToken(Request $request, string $tokenId): string
            {
                return $this->inSession(fn (): string => $this->inner->getToken($request, $tokenId));
            }

            public function isRequestValid(Request $request, string $tokenId): bool
            {
                return $this->inSession(fn (): bool => $this->inner->isRequestValid($request, $tokenId));
            }

            /**
             * @template T
             *
             * @param callable(): T $call
             *
             * @return T
             */
            private function inSession(callable $call): mixed
            {
                $own = $GLOBALS['__middag_test_sesskey'];
                $GLOBALS['__middag_test_sesskey'] = 'anotherSession01';

                try {
                    return $call();
                } finally {
                    $GLOBALS['__middag_test_sesskey'] = $own;
                }
            }
        };
    }

    protected function hostSessionIsPerEntry(): bool
    {
        return true;
    }

    protected function statelessRequest(): Request
    {
        return $this->tokenRequest('tokenOfTheVictim');
    }

    protected function statelessRequestOfAnotherUser(): Request
    {
        return $this->tokenRequest('tokenOfAnotherUser');
    }

    /**
     * The victim's browser session cookie, as Moodle names it and reads it
     * (`MoodleSession` plus `$CFG->sessioncookie`), on the request and in
     * `$_COOKIE`.
     */
    protected function withCookieSession(Request $request): void
    {
        $name = 'MoodleSession' . $GLOBALS['CFG']->sessioncookie;
        $request->cookies->set($name, 'sessionOfTheVictim');
        $_COOKIE[$name] = 'sessionOfTheVictim';
    }

    /**
     * A same-origin request with a Bearer token, run through the authenticator
     * as the plugin's kernel runs a main request: the entry is marked and the
     * gate's login check authenticates the token.
     */
    private function tokenRequest(string $token): Request
    {
        $this->verifier();
        $request = $this->request('POST');
        $request->headers->set('Authorization', 'Bearer ' . $token);

        while ($this->requests?->pop() instanceof Request) {
            // A fresh main request for each token request.
        }

        $this->requests?->push($request);
        $this->authenticator?->markEntry(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
        $this->authenticator?->check();

        return $request;
    }

    private function build(): MoodleSesskeyVerifier
    {
        $this->requests = new RequestStack();
        $this->requests->push(Request::create('https://app.example.test/'));

        $this->authenticator = new MoodleAuthenticator($this->requests, [self::SERVICE]);

        $verifier = new MoodleSesskeyVerifier($this->authenticator);
        $verifier->useHostSession(new MoodleSessionStorage('local_example'));

        return $verifier;
    }
}
