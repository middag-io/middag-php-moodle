<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use core\session\manager;
use Exception;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Moodle\Http\Controller\AbstractApiController;
use moodle_database;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;
use webservice;

/**
 * A web service token is authenticated by Moodle's own token authentication
 * (webservice::authenticate_user()), so every check Moodle makes applies: web
 * services enabled, token expiry, IP restriction, embedded-token session,
 * maintenance mode, service enabled/restricted, confirmed user, suspended user
 * and the nologin auth method.
 *
 * The Moodle class is stood in by a double that refuses with the exception
 * Moodle would throw for each check, while the token table still holds a row
 * that a raw lookup would accept.
 *
 * A token is only accepted on a request that runs without Moodle cookies
 * (NO_MOODLE_COOKIES), which is a constant: each test runs in its own process
 * so a test can decide whether it is defined.
 *
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WstokenAuthenticationTest extends TestCase
{
    private mixed $prevDb;

    private mixed $prevUser;

    protected function setUp(): void
    {
        $this->prevDb = $GLOBALS['DB'] ?? null;
        $this->prevUser = $GLOBALS['USER'] ?? null;
        unset($GLOBALS['__middag_test_session_user']);
        $GLOBALS['DB'] = new class extends moodle_database {
            public function get_record($table, ?array $conditions = null, $fields = '*', $strictness = 0)
            {
                return match ($table) {
                    // Rows a raw lookup would accept: valid, unexpired token, active user.
                    'external_tokens' => (object) ['token' => 'tok', 'validuntil' => 0, 'userid' => 42],
                    'user' => (object) ['id' => 42, 'deleted' => 0, 'suspended' => 0],
                    default => false,
                };
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['DB'] = $this->prevDb;
        $GLOBALS['USER'] = $this->prevUser;
        unset($GLOBALS['__middag_test_session_user']);
        webservice::$handler = null;
    }

    #[Test]
    #[DataProvider('moodleRefusals')]
    public function tokenIsRefusedWhenMoodleRefusesIt(string $reason): void
    {
        $this->cookieless();

        $previous = (object) ['id' => 3];
        $GLOBALS['USER'] = $previous;

        webservice::$handler = static function (string $token) use ($reason): never {
            throw new moodle_exception($reason);
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('The token was accepted although Moodle refuses it: ' . $reason);
        } catch (MiddagAuthenticationException) {
            self::assertSame($previous, $GLOBALS['USER']);
        }
    }

    #[Test]
    #[DataProvider('moodleRefusals')]
    public function refusedTokenRestoresTheUserMoodleSwitchedToBeforeRefusing(string $reason): void
    {
        $this->cookieless();

        // Moodle's authenticate_user() switches the session to the token owner
        // before most of its checks, so a refusal leaves the owner logged in
        // unless the adapter switches back.
        $previous = (object) ['id' => 3];
        $GLOBALS['USER'] = $previous;

        webservice::$handler = static function (string $token) use ($reason): never {
            manager::set_user((object) ['id' => 42]);

            throw new moodle_exception($reason);
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('The token was accepted although Moodle refuses it: ' . $reason);
        } catch (MiddagAuthenticationException) {
            // The double switches $USER to the owner first, as Moodle does.
            self::assertSame($previous, $GLOBALS['USER']);
            self::assertSame($previous, $GLOBALS['__middag_test_session_user'] ?? null);
        }
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function moodleRefusals(): iterable
    {
        yield 'web services disabled' => ['Web services are not enabled in Advanced features.'];

        yield 'token restricted to another IP' => ['Invalid token - IP:203.0.113.9 is not supported'];

        yield 'embedded token whose session is gone' => ['Invalid session based token - session not found or expired'];

        yield 'site in maintenance mode' => ['sitemaintenance'];

        yield 'token of a disabled or other external service' => ["Web service is not available (it doesn't exist or might be disabled)"];

        yield 'service restricted to other users' => ['The user is not allowed for this service.'];

        yield 'unconfirmed user' => ['usernotconfirmed'];

        yield 'user whose auth method is nologin' => ['wsaccessusernologin'];

        yield 'expired token' => ['Invalid token - token expired - check validuntil time for the token'];

        yield 'suspended user' => ['wsaccessusersuspended'];
    }

    #[Test]
    public function unexpectedFailureOfMoodleAuthenticationDeniesTheToken(): void
    {
        $this->cookieless();

        webservice::$handler = static function (string $token): never {
            throw new Exception('database down');
        };

        $this->expectException(MiddagAuthenticationException::class);
        $this->controller()->exposeAuthenticateViaWstoken('tok');
    }

    #[Test]
    public function tokenAcceptedByMoodleAuthenticatesTheRequest(): void
    {
        $this->cookieless();

        $user = new stdClass();
        $user->id = 42;

        webservice::$handler = static function (string $token) use ($user): array {
            self::assertSame('tok', $token);
            $GLOBALS['__middag_test_session_user'] = $user;

            return ['user' => $user, 'token' => new stdClass(), 'service' => (object) ['shortname' => 'local_example_api']];
        };

        $controller = $this->controller();
        $controller->exposeAuthenticateViaWstoken('tok');

        self::assertSame($user, $GLOBALS['__middag_test_session_user']);
        self::assertTrue($controller->exposeAuthenticatedByToken());
    }

    #[Test]
    public function unknownTokenIsDenied(): void
    {
        $this->cookieless();

        webservice::$handler = static function (string $token): never {
            throw new moodle_exception('invalidtoken');
        };

        $this->expectException(MiddagAuthenticationException::class);
        $this->controller()->exposeAuthenticateViaWstoken('nope');
    }

    #[Test]
    public function tokenOnARequestThatCarriesMoodleCookiesIsRefused(): void
    {
        // NO_MOODLE_COOKIES is not defined: the request runs on the browser
        // session, where a token must not be accepted.
        $called = false;
        webservice::$handler = static function (string $token) use (&$called): array {
            $called = true;

            return ['user' => (object) ['id' => 42], 'token' => new stdClass(), 'service' => (object) ['shortname' => 'any']];
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('A token was accepted on a request that carries Moodle cookies.');
        } catch (MiddagAuthenticationException) {
            self::assertFalse($called, 'Moodle token authentication must not run on a request with cookies.');
            self::assertArrayNotHasKey('__middag_test_session_user', $GLOBALS);
        }
    }

    #[Test]
    #[DataProvider('undeclaredServices')]
    public function tokenOfAServiceTheConsumerDidNotDeclareIsRefused(mixed $shortname): void
    {
        $this->cookieless();

        $previous = (object) ['id' => 3];
        $GLOBALS['USER'] = $previous;

        webservice::$handler = static function (string $token) use ($shortname): array {
            $owner = (object) ['id' => 42];
            manager::set_user($owner);

            return ['user' => $owner, 'token' => new stdClass(), 'service' => (object) ['shortname' => $shortname]];
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('A token of an undeclared external service was accepted.');
        } catch (MiddagAuthenticationException) {
            self::assertSame($previous, $GLOBALS['USER']);
            self::assertSame($previous, $GLOBALS['__middag_test_session_user'] ?? null);
        }
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function undeclaredServices(): iterable
    {
        yield 'the mobile app service' => ['moodle_mobile_app'];

        yield 'a service without a shortname' => [null];

        yield 'an empty shortname' => [''];

        yield 'a shortname that differs only in case' => ['LOCAL_EXAMPLE_API'];
    }

    #[Test]
    public function noTokenIsAcceptedWhenTheConsumerDeclaresNoService(): void
    {
        $this->cookieless();

        $called = false;
        webservice::$handler = static function (string $token) use (&$called): array {
            $called = true;

            return ['user' => (object) ['id' => 42], 'token' => new stdClass(), 'service' => (object) ['shortname' => 'moodle_mobile_app']];
        };

        $controller = new class extends AbstractApiController {
            public function exposeAuthenticateViaWstoken(string $token): void
            {
                $this->authenticateViaWstoken($token);
            }
        };

        try {
            $controller->exposeAuthenticateViaWstoken('tok');
            self::fail('A token was accepted although the consumer declared no external service.');
        } catch (MiddagAuthenticationException) {
            self::assertFalse($called, 'Moodle token authentication must not run when no service is declared.');
        }
    }

    #[Test]
    public function tokenIsRefusedWhenTheEntryPointDefinesNoMoodleCookiesAsFalse(): void
    {
        // Only a literal true counts: an entry point that defines the constant
        // as false still runs on the browser session.
        define('NO_MOODLE_COOKIES', false);

        $called = false;
        webservice::$handler = static function (string $token) use (&$called): array {
            $called = true;

            return ['user' => (object) ['id' => 42], 'token' => new stdClass(), 'service' => (object) ['shortname' => 'local_example_api']];
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('A token was accepted although NO_MOODLE_COOKIES is false.');
        } catch (MiddagAuthenticationException) {
            self::assertFalse($called, 'Moodle token authentication must not run when NO_MOODLE_COOKIES is false.');
        }
    }

    #[Test]
    public function tokenIsRefusedWhenNoMoodleCookiesIsTruthyButNotTrue(): void
    {
        define('NO_MOODLE_COOKIES', 1);

        $called = false;
        webservice::$handler = static function (string $token) use (&$called): array {
            $called = true;

            return ['user' => (object) ['id' => 42], 'token' => new stdClass(), 'service' => (object) ['shortname' => 'local_example_api']];
        };

        $this->expectException(MiddagAuthenticationException::class);

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
        } finally {
            self::assertFalse($called);
        }
    }

    /**
     * Run the test as a web service entry point does: without Moodle cookies.
     */
    private function cookieless(): void
    {
        if (!defined('NO_MOODLE_COOKIES')) {
            define('NO_MOODLE_COOKIES', true);
        }
    }

    private function controller(): object
    {
        return new class extends AbstractApiController {
            public function exposeAuthenticateViaWstoken(string $token): void
            {
                $this->authenticateViaWstoken($token);
            }

            /** @return list<string> */
            protected function acceptedTokenServices(): array
            {
                return ['local_example_api'];
            }

            public function exposeAuthenticatedByToken(): bool
            {
                return (new ReflectionProperty(AbstractApiController::class, 'authenticatedByToken'))->getValue($this);
            }
        };
    }
}
