<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security\Fixture;

use core\session\manager;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use webservice;

/**
 * Moodle's globals for the access unit tests: a logged-in user 7, a session,
 * `wwwroot`, and the stub switches cleared after each test.
 *
 * @internal
 */
abstract class SecurityTestCase extends TestCase
{
    /** The stub switches a test may set. */
    private const array SWITCHES = [
        '__middag_test_require_login',
        '__middag_test_require_login_calls',
        '__middag_test_require_login_refuses',
        '__middag_test_require_login_throws',
        '__middag_test_isguest',
        '__middag_test_isloggedin',
        '__middag_test_sesskey',
        '__middag_test_session_user',
        '__middag_test_mfa_ready',
        '__middag_test_change_password_url',
        '__middag_test_login_url',
        '__middag_test_has_capability',
        '__middag_test_capabilities_asked',
        '__middag_test_undefined_capabilities',
        '__middag_test_context_missing_ids',
        '__middag_test_last_capability',
    ];

    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (['USER', 'SESSION', 'CFG'] as $name) {
            $this->saved[$name] = $GLOBALS[$name] ?? null;
        }

        $GLOBALS['USER'] = (object) ['id' => 7, 'auth' => 'manual', 'username' => 'u7', 'password' => 'hash', 'secret' => 'shh', 'sesskey' => 'sesskey000'];
        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['CFG'] ??= new stdClass();
        $GLOBALS['CFG']->wwwroot = 'https://moodle.example';
        $GLOBALS['CFG']->dirroot = '/var/www/moodle';
        unset($GLOBALS['CFG']->forcelogin, $GLOBALS['CFG']->sslproxy, $GLOBALS['CFG']->sessioncookiepath);
        $GLOBALS['__middag_test_sesskey'] = 'sesskey000';
        webservice::$handler = null;
    }

    protected function tearDown(): void
    {
        foreach (self::SWITCHES as $switch) {
            unset($GLOBALS[$switch]);
        }

        foreach ($this->saved as $name => $value) {
            $GLOBALS[$name] = $value;
        }

        webservice::$handler = null;
    }

    /**
     * An authenticator over a stack whose main request is `$request`, marked
     * as the entry of the product's kernel when `$entry` is true.
     *
     * @param list<string> $services
     */
    protected function authenticator(Request $request, array $services = [], bool $entry = true, ?RequestStack $stack = null): MoodleAuthenticator
    {
        $stack ??= new RequestStack();
        $stack->push($request);
        $authenticator = new MoodleAuthenticator($stack, $services);

        if ($entry) {
            $authenticator->markEntry(new RequestEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST));
        }

        return $authenticator;
    }

    /**
     * Moodle accepts every token for the service `$service` and makes its
     * owner, user 42, the session user, as `webservice::authenticate_user()` does.
     */
    protected static function moodleAcceptsTokensOf(string $service, int $owner = 42): void
    {
        webservice::$handler = static function (string $token) use ($service, $owner): array {
            $GLOBALS['__middag_test_token_seen'][] = $token;
            manager::set_user((object) ['id' => $owner, 'auth' => 'webservice']);

            return ['service' => (object) ['shortname' => $service], 'token' => $token];
        };
    }

    protected static function kernel(): HttpKernelInterface
    {
        return new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
    }
}
