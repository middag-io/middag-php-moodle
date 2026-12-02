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

use Exception;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Moodle\Http\Controller\AbstractApiController;
use moodle_database;
use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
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
        webservice::$handler = static function (string $token) use ($reason): never {
            throw new moodle_exception($reason);
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('The token was accepted although Moodle refuses it: ' . $reason);
        } catch (MiddagAuthenticationException) {
            // The session never ends up as the token owner (user 42).
            self::assertNotSame(42, $GLOBALS['__middag_test_session_user']->id ?? null);
        }
    }

    #[Test]
    #[DataProvider('moodleRefusals')]
    public function refusedTokenRestoresTheUserMoodleSwitchedToBeforeRefusing(string $reason): void
    {
        // Moodle's authenticate_user() switches the session to the token owner
        // before most of its checks, so a refusal leaves the owner logged in
        // unless the adapter switches back.
        $previous = (object) ['id' => 3];
        $GLOBALS['USER'] = $previous;

        webservice::$handler = static function (string $token) use ($reason): never {
            \core\session\manager::set_user((object) ['id' => 42]);

            throw new moodle_exception($reason);
        };

        try {
            $this->controller()->exposeAuthenticateViaWstoken('tok');
            self::fail('The token was accepted although Moodle refuses it: ' . $reason);
        } catch (MiddagAuthenticationException) {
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
        webservice::$handler = static function (string $token): never {
            throw new Exception('database down');
        };

        $this->expectException(MiddagAuthenticationException::class);
        $this->controller()->exposeAuthenticateViaWstoken('tok');
    }

    #[Test]
    public function tokenAcceptedByMoodleAuthenticatesTheRequest(): void
    {
        $user = new stdClass();
        $user->id = 42;

        webservice::$handler = static function (string $token) use ($user): array {
            self::assertSame('tok', $token);
            $GLOBALS['__middag_test_session_user'] = $user;

            return ['user' => $user, 'token' => new stdClass(), 'service' => new stdClass()];
        };

        $controller = $this->controller();
        $controller->exposeAuthenticateViaWstoken('tok');

        self::assertSame($user, $GLOBALS['__middag_test_session_user']);
        self::assertTrue($controller->exposeAuthenticatedByToken());
    }

    #[Test]
    public function unknownTokenIsDenied(): void
    {
        webservice::$handler = static function (string $token): never {
            throw new moodle_exception('invalidtoken');
        };

        $this->expectException(MiddagAuthenticationException::class);
        $this->controller()->exposeAuthenticateViaWstoken('nope');
    }

    private function controller(): object
    {
        return new class extends AbstractApiController {
            public function exposeAuthenticateViaWstoken(string $token): void
            {
                $this->authenticateViaWstoken($token);
            }

            public function exposeAuthenticatedByToken(): bool
            {
                return (new ReflectionProperty(AbstractApiController::class, 'authenticatedByToken'))->getValue($this);
            }
        };
    }
}
