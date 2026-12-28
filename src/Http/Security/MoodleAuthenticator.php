<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

use core\context\system;
use core\exception\require_login_exception;
use core\session\manager;
use LogicException;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use moodle_exception;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use WeakMap;
use webservice;
use webservice_access_exception;

/**
 * The login strategy of the access gate on Moodle.
 *
 * `check()` is Moodle's own login check at system context with the redirect
 * prevented, `require_login(null, false, null, false, true)`: no course is
 * checked, no redirect is sent and no `wantsurl` is written. It answers false
 * for a caller who is not logged in, for the guest user, for the steps Moodle
 * is waiting for (a forced password change, an incomplete profile, the site
 * policy, a course-bound "login as") and, on a session entry, for a pending
 * second factor of `tool_mfa`. Any other failure of Moodle is not caught.
 *
 * A "login as" bound to a course is refused by the adapter itself, with
 * Moodle's own `loginasonecourse` refusal: `require_login()` raises it only
 * for a course other than the site, and the check runs at system context. In
 * the HTTP gate every framework route counts as outside the course, so a
 * course-bound "login as" reaches no framework route. A "login as" whose
 * context is missing or unreadable is refused as well.
 *
 * On an entry without Moodle cookies, a token of the main request (the
 * {@see self::TOKEN_HEADER} header, else `Authorization: Bearer`) is handed
 * to Moodle's `webservice::authenticate_user()` and accepted only for one of
 * the plugin's declared external services; the request is then stateless.
 * A request with a token in its address (`wstoken`) is refused there, also
 * when a header has one: the address reaches logs that nobody can clean.
 * Under `WS_SERVER` Moodle's server authenticated the caller already, and the
 * request is stateless without a second authentication. A token on a session
 * entry is ignored.
 *
 * The answer is kept per main request of the `RequestStack`, with the
 * `$USER->id` it was computed for: a sub-request shares it, another main
 * request or another user computes again. No request attribute can make a
 * request stateless.
 *
 * `login()` and `logout()` throw: the session belongs to Moodle's login page
 * and `require_logout()`.
 *
 * @api
 */
final class MoodleAuthenticator implements AuthenticatorInterface
{
    /**
     * The header that carries a web-service token to MIDDAG, read before
     * `Authorization: Bearer`. Moodle's own router (5.3 and newer) consumes
     * `Authorization: Bearer` for its API keys and OAuth2 before MIDDAG sees
     * the request, so this header is the one to send. It counts only where a
     * token does: on an entry without Moodle cookies, on the main request.
     */
    public const string TOKEN_HEADER = 'X-Middag-Token';

    /** The text of the refusal of a token in the address. It never holds the token. */
    public const string ADDRESS_REFUSAL = 'A token in the address (wstoken) is refused. Send it in the ' . self::TOKEN_HEADER . ' header.';

    /**
     * The attribute of a main request refused for the token in its address, for
     * the answer to say why: the gate knows only that nobody is logged in.
     *
     * @internal
     */
    public const string ADDRESS_ATTRIBUTE = '_middag_token_in_address';

    /** The listener priority of {@see self::markEntry()} on `kernel.request`, after the router (32). */
    public const int ENTRY_PRIORITY = 8;

    /** The listener priority of {@see self::markGranted()} on `kernel.controller`, after the gate (128). */
    public const int GRANTED_PRIORITY = 63;

    /** The `moodle_exception` codes of `require_login()` that are a refusal, not a failure. */
    private const array LOGIN_REFUSALS = [
        'forcepasswordchangenotice',
        'nopasswordchangeforced',
        'usernotfullysetup',
        'sitepolicynotagreed',
        'loginasonecourse',
    ];

    /** The `moodle_exception` codes of `webservice::authenticate_user()` that are a refusal. */
    private const array TOKEN_REFUSALS = [
        'invalidtoken',
        'sitemaintenance',
        'usernotconfirmed',
        'wsaccessusersuspended',
        'wsaccessusernologin',
        'passwordisexpired',
    ];

    /** @var WeakMap<Request, array{user: int, authenticated: bool, stateless: bool, pending: ?string}> */
    private WeakMap $answers;

    /** @var WeakMap<Request, true> the requests this plugin's kernel handles as its main request */
    private WeakMap $entries;

    /** @var WeakMap<Request, true> the requests that the access gate let through */
    private WeakMap $granted;

    /**
     * @param list<string> $acceptedTokenServices the shortnames of the external services whose tokens are a credential; none by default
     */
    public function __construct(
        private readonly RequestStack $requests,
        private readonly array $acceptedTokenServices = [],
    ) {
        $this->answers = new WeakMap();
        $this->entries = new WeakMap();
        $this->granted = new WeakMap();
    }

    /**
     * Remember the request the plugin's kernel handles as `MAIN_REQUEST`.
     * Only such a request may carry a token: a sub-request and a request that
     * a callback outside the kernel pushed never authenticate one.
     *
     * @internal a `kernel.request` listener
     */
    public function markEntry(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->entries[$event->getRequest()] = true;
        }
    }

    /**
     * The gate stops the event when it refuses, so a request that comes here
     * was granted: a public route that asks who is logged in keeps its format.
     *
     * @internal a `kernel.controller` listener
     */
    public function markGranted(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $this->granted[$request] = true;

        if ($request->attributes->getBoolean(self::ADDRESS_ATTRIBUTE)) {
            $request->setRequestFormat(null);
        }
    }

    /**
     * Give the refusal of a token in the address its own text, before the line
     * of the log and the answer are written.
     *
     * @internal a `kernel.exception` listener
     */
    public function nameTheHeader(ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof MiddagAuthenticationException && $event->getRequest()->attributes->getBoolean(self::ADDRESS_ATTRIBUTE)) {
            $event->setThrowable(new MiddagAuthenticationException(self::ADDRESS_REFUSAL));
        }
    }

    public function check(): bool
    {
        $main = $this->mainRequest();
        $answer = $this->answers[$main] ?? null;

        if ($answer === null || $answer['user'] !== $this->currentUserId()) {
            $answer = $this->compute($main);
            $this->answers[$main] = $answer;
        }

        return $answer['authenticated'];
    }

    /**
     * Whether the main request of `$request`'s stack is stateless: Moodle
     * accepted its token, or Moodle's web-service server runs it. Read by the
     * sesskey verifier in the same gate decision that ran {@see self::check()}.
     *
     * @internal
     */
    public function isStateless(Request $request): bool
    {
        $main = $this->requests->getMainRequest() ?? $request;
        $answer = $this->answers[$main] ?? null;

        return $answer !== null && $answer['stateless'] && $answer['user'] === $this->currentUserId();
    }

    public function id(): ?int
    {
        if (!$this->requests->getMainRequest() instanceof Request || !$this->check()) {
            return null;
        }

        return $this->currentUserId();
    }

    /**
     * The session user's record, without `password` and `secret`.
     *
     * @return null|array<string, mixed>
     */
    public function user(): ?array
    {
        if ($this->id() === null) {
            return null;
        }

        $record = get_object_vars($GLOBALS['USER']);
        unset($record['password'], $record['secret']);

        return $record;
    }

    /**
     * The step Moodle is waiting for after a refusal of a logged-in user (the
     * password change, the profile, the site policy, the second factor, the
     * course of a course-bound "login as"), or Moodle's login page.
     */
    public function loginPath(): string
    {
        $main = $this->requests->getMainRequest();
        $pending = $main instanceof Request ? ($this->answers[$main]['pending'] ?? null) : null;

        return $pending ?? get_login_url();
    }

    public function login(int|string $userId, array $attributes = []): void
    {
        throw new LogicException("The Moodle session belongs to Moodle's login page: the library never logs a user in.");
    }

    public function logout(): void
    {
        throw new LogicException('The Moodle session belongs to require_logout(): the library never logs a user out.');
    }

    /**
     * {@inheritDoc}
     *
     * The sessions are Moodle's. A web service token is not a session and stays.
     */
    public function endAllSessions(int|string $userId, bool $keepCurrent = false): void
    {
        manager::destroy_user_sessions((int) $userId, $keepCurrent ? (session_id() ?: null) : null);
    }

    private function mainRequest(): Request
    {
        return $this->requests->getMainRequest()
            ?? throw new LogicException("The Moodle authenticator was asked without a request: push the request on the kernel's RequestStack first.");
    }

    /**
     * @return array{user: int, authenticated: bool, stateless: bool, pending: ?string}
     */
    private function compute(Request $main): array
    {
        if (MoodleEntry::isWebServiceServer()) {
            // Moodle's server authenticated the token and restricted the
            // function to its service: no second authentication, no factor.
            [$authenticated, $pending] = $this->loginCheck(false);

            return $this->answer($authenticated, true, $pending);
        }

        if (!MoodleEntry::isCookieless()) {
            [$authenticated, $pending] = $this->loginCheck(true);

            return $this->answer($authenticated, false, $pending);
        }

        if (isset($this->entries[$main]) && self::hasTokenInAddress($main)) {
            $main->attributes->set(self::ADDRESS_ATTRIBUTE, true);

            // A system sent it, and not a person: the login page would not help.
            if (!isset($this->granted[$main])) {
                $main->setRequestFormat('json');
            }

            return $this->answer(false, false, null);
        }

        $token = isset($this->entries[$main]) ? $this->tokenOf($main) : null;

        if ($token === null) {
            [$authenticated, $pending] = $this->loginCheck(false);

            return $this->answer($authenticated, false, $pending);
        }

        return $this->tokenStep($token);
    }

    /**
     * @return array{user: int, authenticated: bool, stateless: bool, pending: ?string}
     */
    private function tokenStep(string $token): array
    {
        if ($this->acceptedTokenServices === []) {
            return $this->answer(false, false, null);
        }

        $startUser = $GLOBALS['USER'] ?? null;
        $startSession = $GLOBALS['SESSION'] ?? null;
        $outcome = [false, null];

        try {
            $outcome = $this->tokenOutcome($token);
        } finally {
            if (!$outcome[0]) {
                manager::set_user($startUser instanceof stdClass ? $startUser : (object) ['id' => 0]);
                $GLOBALS['SESSION'] = $startSession;
            }
        }

        // Built after the restore, so a refused token records the user the
        // request started with and the next check() reuses the answer.
        return $this->answer($outcome[0], $outcome[0], $outcome[1]);
    }

    /**
     * Moodle's authentication of `$token`, then its login check for the token
     * user when the token belongs to an accepted service.
     *
     * @return array{0: bool, 1: ?string} whether the token user passes, and the step Moodle waits for
     */
    private function tokenOutcome(string $token): array
    {
        if (!class_exists(webservice::class, false)) {
            require_once $GLOBALS['CFG']->dirroot . '/webservice/lib.php';
        }

        try {
            $result = (new webservice())->authenticate_user($token);
        } catch (webservice_access_exception) {
            return [false, null];
        } catch (moodle_exception $moodleException) {
            if (\in_array($moodleException->errorcode, self::TOKEN_REFUSALS, true)) {
                return [false, null];
            }

            throw $moodleException;
        }

        $service = $result['service'] ?? null;
        $shortname = \is_object($service) ? ($service->shortname ?? null) : null;

        if (!\is_string($shortname) || $shortname === '' || !\in_array($shortname, $this->acceptedTokenServices, true)) {
            return [false, null];
        }

        return $this->loginCheck(false);
    }

    /**
     * Moodle's login check at system context with the redirect prevented.
     *
     * @return array{0: bool, 1: ?string} whether the user passes, and the step Moodle waits for
     */
    private function loginCheck(bool $secondFactor): array
    {
        try {
            require_login(null, false, null, false, true);
            $this->refuseLoginAsOutsideItsContext(system::instance());
        } catch (require_login_exception) {
            return [false, null];
        } catch (moodle_exception $moodleException) {
            if (!\in_array($moodleException->errorcode, self::LOGIN_REFUSALS, true)) {
                throw $moodleException;
            }

            return [false, $this->pendingStep($moodleException)];
        }

        if (isguestuser()) {
            return [false, null];
        }

        if ($secondFactor && $this->secondFactorPending()) {
            return [false, $this->wwwroot() . '/admin/tool/mfa/auth.php'];
        }

        return [true, null];
    }

    /**
     * Throw Moodle's `loginasonecourse` refusal when the session is a "login
     * as" bound to a context below the system (course, category, module,
     * user) and `$route` is not inside it, or a "login as" whose context is
     * missing or unreadable. The step is the course page for a course, and
     * Moodle's login page for any other level.
     *
     * @throws moodle_exception
     */
    private function refuseLoginAsOutsideItsContext(object $route): void
    {
        if (!manager::is_loggedinas()) {
            return;
        }

        $loginAs = $GLOBALS['USER']->loginascontext ?? null;

        if (!\is_object($loginAs) || !isset($loginAs->contextlevel)) {
            // Fail closed: a "login as" whose scope cannot be read.
            throw new moodle_exception('loginasonecourse');
        }

        if (!LoginAsScope::refuses($loginAs, $route)) {
            return;
        }

        $step = (int) $loginAs->contextlevel === CONTEXT_COURSE ? $this->wwwroot() . '/course/view.php?id=' . (int) ($loginAs->instanceid ?? 0) : '';

        throw new moodle_exception('loginasonecourse', '', $step);
    }

    /**
     * @return array{user: int, authenticated: bool, stateless: bool, pending: ?string}
     */
    private function answer(bool $authenticated, bool $stateless, ?string $pending): array
    {
        return ['user' => $this->currentUserId(), 'authenticated' => $authenticated, 'stateless' => $stateless, 'pending' => $pending];
    }

    /**
     * The token of a request: the {@see self::TOKEN_HEADER} header, else
     * `Authorization: Bearer`.
     */
    private function tokenOf(Request $request): ?string
    {
        $own = $request->headers->get(self::TOKEN_HEADER);

        if (\is_string($own) && trim($own) !== '') {
            return trim($own);
        }

        $header = $request->headers->get('Authorization');

        if (\is_string($header) && preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private static function hasTokenInAddress(Request $request): bool
    {
        return !\in_array($request->query->all()['wstoken'] ?? '', ['', []], true);
    }

    /**
     * `tool_mfa` is ready, the session is not a "login as" and the second
     * factor is not passed yet.
     */
    private function secondFactorPending(): bool
    {
        if (!class_exists(\tool_mfa\manager::class) || !\tool_mfa\manager::is_ready()) {
            return false;
        }

        if (!empty($GLOBALS['USER']->realuser)) {
            return false;
        }

        return empty($GLOBALS['SESSION']->tool_mfa_authenticated);
    }

    private function pendingStep(moodle_exception $refusal): string
    {
        return match ($refusal->errorcode) {
            'forcepasswordchangenotice', 'nopasswordchangeforced' => $this->changePasswordUrl(),
            'usernotfullysetup' => $this->wwwroot() . '/user/edit.php?id=' . $this->currentUserId(),
            'sitepolicynotagreed' => \is_string($refusal->a) && $refusal->a !== '' ? $refusal->a : get_login_url(),
            default => $refusal->link !== '' ? $refusal->link : get_login_url(),
        };
    }

    private function changePasswordUrl(): string
    {
        $auth = $GLOBALS['USER']->auth ?? null;

        if (\is_string($auth) && $auth !== '') {
            try {
                $url = get_auth_plugin($auth)->change_password_url();
            } catch (moodle_exception) {
                $url = null;
            }

            if ($url !== null) {
                return $url->out(false);
            }
        }

        return $this->wwwroot() . '/login/change_password.php';
    }

    private function wwwroot(): string
    {
        return rtrim((string) ($GLOBALS['CFG']->wwwroot ?? ''), '/');
    }

    private function currentUserId(): int
    {
        $user = $GLOBALS['USER'] ?? null;

        return \is_object($user) && isset($user->id) ? (int) $user->id : 0;
    }
}
