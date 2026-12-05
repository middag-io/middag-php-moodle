<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Controller;

use core\session\manager;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Moodle\Support\LangSupport;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use webservice;

/**
 * Base API Controller.
 *
 * Forces JSON responses for all endpoints.
 * Standardizes the response envelope: { success: bool, data: mixed, message: string }.
 * The final preHandle() of the base runs configureRoute(), then
 * {@see self::authenticateRoute()} (web service token, then the Moodle
 * session), then the login and capability checks, then CSRF, then
 * {@see self::completeRoute()} (page setup). The token and CSRF gates are
 * final; a consumer configures the route in configureRoute() and declares the
 * external services whose tokens it accepts in
 * {@see self::acceptedTokenServices()}.
 *
 * @api
 */
abstract class AbstractApiController extends AbstractController
{
    /** Set by the kernel when the route carries #[auth(login: false)]. */
    private bool $publicRoute = false;

    /**
     * True once this request was authenticated by a web-service token.
     *
     * The CSRF gate keys off this, NOT off {@see self::isWsRequest()}: that one
     * only reports that an `Authorization`/`wstoken` value is present, so a
     * session-authenticated request carrying any junk Bearer header would
     * exempt itself from the check.
     */
    private bool $authenticatedByToken = false;

    /**
     * Signals to the controller that this route is public.
     * Called by the kernel when it detects #[auth(login: false)].
     * Must not be called manually from actions.
     */
    public function disableAuthentication(): void
    {
        $this->publicRoute = true;
    }

    /**
     * @return bool
     */
    public function isWsRequest(): bool
    {
        return !in_array($this->extractBearerToken(), [null, '', '0'], true) || !is_null($this->request->query->get('wstoken'));
    }

    /**
     * Start a route dispatch. The public-route mark of the previous route is
     * cleared here, outside the overridable resetRequestState() hook, before
     * the kernel applies the new route's flags.
     *
     * @internal called by the kernel, not by actions
     */
    final public function beginRoute(): void
    {
        parent::beginRoute();

        $this->publicRoute = false;
        $this->authenticatedByToken = false;
    }

    /**
     * Another request or another route also clears the public-route mark and
     * the token authentication of the previous one.
     */
    protected function resetRequestState(): void
    {
        parent::resetRequestState();

        $this->publicRoute = false;
        $this->authenticatedByToken = false;
    }

    /**
     * Authenticate the API request (web service token, then the Moodle
     * session) before the route's checks, so the token exemption of the CSRF
     * check is known when it runs.
     *
     * @internal
     */
    final protected function authenticateRoute(): void
    {
        // The token exemption belongs to this request only: it is set again
        // below when this request carries a valid token, whatever a subclass
        // does with resetRequestState().
        $this->authenticatedByToken = false;

        if ($this->requiresAuthentication()) {
            $this->authenticateApiRequest();
        }
    }

    /**
     * After the checks: handle() resolves the context and sets up the page.
     *
     * @internal
     */
    final protected function completeRoute(): void
    {
        $this->handle();
    }

    /**
     * Whether this endpoint requires authentication.
     *
     * Returns false when the route was marked with #[auth(login: false)].
     * Can be overridden in a subclass to disable auth for the whole controller.
     */
    protected function requiresAuthentication(): bool
    {
        return !$this->publicRoute;
    }

    /**
     * API exemptions on top of the base gate.
     *
     * - Requests authenticated by wstoken: no session cookie is involved, so
     *   there is nothing for a third-party page to ride.
     *
     * Public routes (`requiresAuthentication() === false`: webhook receivers and
     * token endpoints) get no exemption of their own. Called without a Moodle
     * session, they pass, because the base check only protects a logged-in
     * caller; called from a browser that carries a logged-in session, they need
     * the sesskey like any other route, because a third-party page could forge
     * that request.
     */
    final protected function verifyCsrf(): void
    {
        if ($this->authenticatedByToken) {
            return;
        }

        parent::verifyCsrf();
    }

    /**
     * Check if the request expects a JSON response.
     * Always true for API controllers to force JSON logic.
     */
    protected function isJson(): bool
    {
        return true;
    }

    // =========================================================================
    // API Authentication
    // =========================================================================

    /**
     * Override: API controllers check session state and throw typed exceptions
     * instead of letting Moodle redirect or die.
     *
     * - Not logged in / guest → MiddagAuthenticationException (401)
     *
     * CSRF is not checked here: see preHandle() / verifyCsrf().
     */
    final protected function requireLogin(): void
    {
        if ($this->requireLogin) {
            if (!$this->authentication()->isLoggedIn() || $this->authentication()->isGuest()) {
                throw new MiddagAuthenticationException(
                    LangSupport::getString('accessdenied', 'admin'),
                );
            }
            $this->requiredLogin = true;
        }

        // Sesskey moved to preHandle()/verifyCsrf(). The old branch here was
        // exempted by isWsRequest() — header presence, not authentication.
    }

    /**
     * Authenticate the API request.
     *
     * Dual auth: wstoken (Moodle webservice token) first,
     * then fallback to Moodle session.
     *
     * A product-level "API enabled" policy gate is NOT enforced here: that is
     * host-product vocabulary and belongs to the consumer's own API controller
     * or middleware, not this generic adapter base class.
     *
     * @throws MiddagAuthenticationException if auth fails
     */
    protected function authenticateApiRequest(): void
    {
        if ($this->authentication()->isLoggedIn()) {
            return;
        }

        $token = $this->resolveApiToken();
        if ($token !== null) {
            $this->authenticateViaWstoken($token);

            return;
        }

        // Fallback: Moodle session. No sesskey wiring here — it used to live
        // below an early `return` taken by every logged-in request, so it never
        // ran; the gate is now unconditional in preHandle() via verifyCsrf().
        $this->setRequireLogin();
    }

    /**
     * Resolve token from query param or Authorization header.
     */
    final protected function resolveApiToken(): ?string
    {
        $query_token = $this->request->query->get('wstoken');
        if ($query_token !== null && $query_token !== '') {
            return (string) $query_token;
        }

        return $this->extractBearerToken();
    }

    /**
     * Extract token from Authorization header.
     */
    final protected function extractBearerToken(): ?string
    {
        $header = $this->request->headers->get('Authorization', '');

        if ($header === '' || $header === null) {
            return null;
        }

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return trim($matches[1]);
        }

        return $header;
    }

    /**
     * Authenticate a web service token through Moodle's own token authentication.
     *
     * Delegating keeps every check Moodle makes: web services enabled, token
     * expiry, IP restriction, the session of an embedded token, maintenance
     * mode, the external service being enabled (and its user restrictions), a
     * confirmed and not suspended user, and an auth method other than nologin.
     * Moodle also sets $USER on success. Any refusal, and any unexpected
     * failure, denies the request and switches the session back to the user
     * the request started with.
     *
     * A token is only accepted on an entry point that defines
     * NO_MOODLE_COOKIES as true, so it never authenticates a request that
     * runs on a browser session.
     *
     * The token must also belong to an external service the consumer declared
     * in {@see self::acceptedTokenServices()}; none is declared by default.
     *
     * @throws MiddagAuthenticationException if Moodle does not accept the token
     */
    final protected function authenticateViaWstoken(string $token): void
    {
        // A token is only a credential on an entry point that runs without
        // Moodle cookies. On the browser session, accepting it would switch
        // that session to the token owner.
        if (!$this->runsWithoutMoodleCookies()) {
            throw new MiddagAuthenticationException(LangSupport::getString('accessdenied', 'admin'));
        }

        // Deny by default: with no external service declared, no token is a
        // credential for this API.
        $services = $this->acceptedTokenServices();

        if ($services === []) {
            throw new MiddagAuthenticationException(LangSupport::getString('accessdenied', 'admin'));
        }

        // Moodle switches the session to the token owner before most of its
        // checks, so a refusal would leave the owner logged in: keep the user
        // the request started with and switch back to it on any refusal.
        $previous = $GLOBALS['USER'] ?? null;

        try {
            global $CFG;

            if (!class_exists('webservice', false)) {
                require_once $CFG->dirroot . '/webservice/lib.php';
            }

            $result = (new webservice())->authenticate_user($token);
        } catch (Throwable $throwable) {
            $this->restoreSessionUser($previous);

            throw new MiddagAuthenticationException(LangSupport::getString('accessdenied', 'admin'), $throwable->getCode(), previous: $throwable);
        }

        // A token Moodle accepts may belong to any enabled external service
        // (the mobile app's, for one): only the services the consumer declared
        // reach this API.
        $service = $result['service'] ?? null;
        $shortname = is_object($service) ? ($service->shortname ?? null) : null;

        if (!is_string($shortname) || $shortname === '' || !in_array($shortname, $services, true)) {
            $this->restoreSessionUser($previous);

            throw new MiddagAuthenticationException(LangSupport::getString('accessdenied', 'admin'));
        }

        $this->authenticatedByToken = true;
    }

    /**
     * The shortnames of the external services whose tokens this API accepts.
     *
     * Deny by default: with none declared, no web service token is accepted.
     * A consumer that exposes its API to tokens overrides this with the
     * shortnames of its own external services (`db/services.php`). A service
     * without a shortname can never match. The comparison is exact.
     *
     * @return list<string>
     */
    protected function acceptedTokenServices(): array
    {
        return [];
    }

    /**
     * Return a JSON response with 'success' wrapper.
     *
     * @param mixed $data   Data to return
     * @param int   $status HTTP status code (default is 200)
     *
     * @return JsonResponse
     */
    protected function jsonResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $this->ensurePreHandled();
        // Normalize data structure
        $payload = is_array($data) ? $data : ['data' => $data];

        $payload['success'] ??= $status >= Response::HTTP_OK && $status < Response::HTTP_MULTIPLE_CHOICES;

        return parent::jsonResponse($payload, $status);
    }

    /**
     * Override error page to return JSON.
     *
     * @param string $message
     * @param int    $status
     *
     * @return Response
     */
    protected function errorPage(string $message, int $status = Response::HTTP_BAD_REQUEST): Response
    {
        return $this->errorResponse($message, $status);
    }

    /**
     * Send a standardized JSON error response.
     *
     * @param string $message User-friendly error message
     * @param int    $status  HTTP Status Code
     * @param mixed  $debug   Optional debug data (only shown in developer mode)
     *
     * @return JsonResponse
     */
    protected function errorResponse(string $message, int $status = Response::HTTP_BAD_REQUEST, mixed $debug = null): JsonResponse
    {
        $data = [
            'success' => false,
            'message' => $message,
            'error_code' => $status,
        ];

        // Include debug info only if Moodle debugging is enabled
        if ($debug !== null && debugging('', DEBUG_DEVELOPER)) {
            $data['debug'] = $debug;
        }

        return new JsonResponse($data, $status);
    }

    /**
     * Helper for 201 Created.
     */
    protected function created(mixed $data = []): JsonResponse
    {
        return $this->jsonResponse($data, Response::HTTP_CREATED);
    }

    /**
     * Helper for 204 No Content.
     */
    protected function noContent(): Response
    {
        $this->ensurePreHandled();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Helper for 404 Not Found.
     */
    protected function notFound(string $message = 'Resource not found'): JsonResponse
    {
        return $this->errorResponse($message, Response::HTTP_NOT_FOUND);
    }

    /**
     * Helper for 403 Forbidden.
     */
    protected function forbidden(string $message = 'Access denied'): JsonResponse
    {
        return $this->errorResponse($message, Response::HTTP_FORBIDDEN);
    }

    /**
     * True when the entry point declared NO_MOODLE_COOKIES as true before
     * Moodle's setup, as Moodle's own web service servers do.
     */
    private function runsWithoutMoodleCookies(): bool
    {
        return (get_defined_constants()['NO_MOODLE_COOKIES'] ?? false) === true;
    }

    /**
     * Switch the session back to the user the request started with.
     *
     * Without a user object to go back to, the session falls to an anonymous
     * user (id 0), never to the token owner.
     */
    private function restoreSessionUser(mixed $previous): void
    {
        manager::set_user(is_object($previous) ? $previous : (object) ['id' => 0]);
    }

    /**
     * Runs the page setup if it has not run yet.
     *
     * Mirrors the render() behavior of the base controller for endpoints that
     * return JSON directly: handle() resolves the context and applies the
     * login and capability flags before the response is sent.
     */
    private function ensurePreHandled(): void
    {
        if (!$this->handled) {
            // handle() and not preHandle(): the route's checks ran in the
            // final preHandle() (configureRoute(), authenticateRoute(), the
            // checks, completeRoute()). This covers a controller built outside
            // a kernel route, so the flags still apply before the response.
            $this->handle();
        }
    }
}
