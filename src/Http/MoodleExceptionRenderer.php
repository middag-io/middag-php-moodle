<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http;

use core\exception\moodle_exception;
use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use Middag\Framework\Exception\ErrorCode;
use Middag\Framework\Exception\MiddagAuthenticationException;
use Middag\Framework\Exception\MiddagAuthorizationException;
use Middag\Framework\Exception\MiddagCsrfTokenMismatchException;
use Middag\Framework\Http\Contract\ExceptionRendererInterface;
use Middag\Moodle\Support\AuthSupport;
use Middag\Moodle\Support\OutputSupport;
use Middag\Moodle\Support\SessionSupport;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Exception renderer that answers Moodle access refusals as Moodle does.
 *
 * Moodle's access checks (`require_capability()`, `require_login()`) throw
 * `moodle_exception` subclasses that the framework kernel does not know, so
 * they would surface as a generic 500. The adapter's own gate (the route's
 * capabilities, the CSRF check, an API caller who is not logged in) refuses
 * with the framework's `MiddagAuthorizationException` and
 * `MiddagAuthenticationException`, which the kernel would answer with the
 * generic `framework_error`. This renderer maps both families to what the
 * refusal means:
 *
 *  - a missing capability answers 403: JSON with the code `forbidden`, and a
 *    browser gets Moodle's own permission page (the generic 403 of the wrapped
 *    renderer when Moodle cannot render it);
 *  - a failed login requirement, for a caller who is not logged in or is the
 *    guest user, answers 401 with the code `unauthenticated` for JSON and
 *    sends a browser to the login page, which returns it to the requested page
 *    afterwards: a redirect for a page request, 409 with `X-Inertia-Location`
 *    for an Inertia visit. The return URL is the one Moodle builds for the
 *    current page (`qualified_me()`), not one taken from the request headers;
 *  - a failed login requirement for a logged-in caller (not enrolled, a hidden
 *    course, maintenance) is a refusal, answered as a missing capability.
 *
 * A request the kernel marked with {@see self::JSON_ONLY_ATTRIBUTE} (a route of
 * an API controller) is answered as JSON whatever its Accept header says, so a
 * token client never gets a login redirect.
 *
 * Everything else is passed through unchanged, so the wrapped renderer keeps
 * deciding the response for every other error. A throwable passed through with
 * a status of 500 or more is logged first, at error level with its trace, so a
 * server error never leaves the site without a record.
 *
 * @internal
 */
final readonly class MoodleExceptionRenderer implements ExceptionRendererInterface
{
    /** Request attribute set by the kernel on the routes of an API controller. */
    public const string JSON_ONLY_ATTRIBUTE = '_middag_json_only';

    public function __construct(
        private ExceptionRendererInterface $inner,
        private LoggerInterface $logger = new NullLogger(),
    ) {}

    public function render(
        Throwable $throwable,
        Request $request,
        int $statusCode,
        string $errorCode,
        string $message,
        bool $isJson,
    ): Response {
        if ($request->attributes->getBoolean(self::JSON_ONLY_ATTRIBUTE)) {
            $isJson = true;
        }

        if ($throwable instanceof required_capability_exception) {
            return $this->forbidden($throwable, $request, $isJson);
        }

        if ($throwable instanceof MiddagAuthorizationException) {
            return $this->forbidden($throwable, $request, $isJson);
        }

        if ($throwable instanceof require_login_exception || $throwable instanceof MiddagAuthenticationException) {
            // A logged-in caller refused by the login check (not enrolled, a
            // hidden course, maintenance) would gain nothing from the login
            // page: answer as a refusal.
            if (!AuthSupport::canLogInToProceed()) {
                return $this->forbidden($throwable, $request, $isJson);
            }

            if (!$isJson) {
                SessionSupport::setWantsUrlToCurrentPage();

                // An Inertia visit is an XHR: a plain redirect would load the
                // login page inside it. 409 with X-Inertia-Location makes the
                // client leave for the login page with a full visit.
                if ($request->headers->has('X-Inertia')) {
                    return new Response('', Response::HTTP_CONFLICT, ['X-Inertia-Location' => AuthSupport::loginUrl()]);
                }

                return new RedirectResponse(AuthSupport::loginUrl());
            }

            return $this->inner->render($throwable, $request, Response::HTTP_UNAUTHORIZED, 'unauthenticated', 'Unauthorized', $isJson);
        }

        if ($statusCode >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            try {
                $this->logServerError($throwable, $request, $statusCode);
            } catch (Throwable $loggerFailure) {
                // A failing logger must not replace the error being answered.
                error_log(sprintf('[middag.error] Logger failed (%s) while recording a %d answer.', $loggerFailure::class, $statusCode));
            }
        }

        return $this->inner->render($throwable, $request, $statusCode, $errorCode, $message, $isJson);
    }

    /**
     * Record a server error with its trace. The response body says only
     * "Server Error" unless debugging is displayed, so this is the one place
     * the cause is kept.
     */
    private function logServerError(Throwable $throwable, Request $request, int $statusCode): void
    {
        $this->logger->error(
            sprintf(
                'Uncaught %s answered %d on %s %s: %s in %s:%d',
                $throwable::class,
                $statusCode,
                $request->getMethod(),
                $request->getPathInfo(),
                $throwable->getMessage(),
                $throwable->getFile(),
                $throwable->getLine(),
            ) . "\n" . $this->traceWithoutArguments($throwable),
            ['exception' => $throwable],
        );
    }

    /**
     * The trace in getTraceAsString()'s layout, without argument values: with
     * zend.exception_ignore_args off they would carry credentials or tokens
     * passed to a frame into the log.
     */
    private function traceWithoutArguments(Throwable $throwable): string
    {
        $lines = [];

        foreach ($throwable->getTrace() as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s: %s%s%s()',
                $index,
                isset($frame['file']) ? sprintf('%s(%d)', $frame['file'], $frame['line'] ?? 0) : '[internal function]',
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'],
            );
        }

        $lines[] = sprintf('#%d {main}', count($lines));

        return implode("\n", $lines);
    }

    /**
     * 403: Moodle's own error page for a browser, the wrapped renderer's 403
     * for JSON or when Moodle cannot render its page.
     *
     * A refusal that is not a Moodle exception (the gate's own) is shown with a
     * Moodle string: `invalidsesskey` for a CSRF refusal, `accessdenied`
     * otherwise. The gate's message goes to the debug info, which Moodle shows
     * only with developer debugging on.
     */
    private function forbidden(Throwable $throwable, Request $request, bool $isJson): Response
    {
        if (!$isJson) {
            $page = match (true) {
                $throwable instanceof moodle_exception => $throwable,
                $throwable instanceof MiddagCsrfTokenMismatchException => new moodle_exception('invalidsesskey', 'error', '', null, $throwable->getMessage()),
                default => new moodle_exception('accessdenied', 'admin', '', null, $throwable->getMessage()),
            };

            try {
                return new Response(OutputSupport::exceptionPage($page), Response::HTTP_FORBIDDEN);
            } catch (Throwable) {
                // The page could not be set up: answer the generic 403 below.
            }
        }

        // A CSRF refusal keeps its envelope code, `csrf_token_mismatch`.
        $code = $throwable instanceof MiddagCsrfTokenMismatchException ? ErrorCode::CSRF_TOKEN_MISMATCH : 'forbidden';

        return $this->inner->render($throwable, $request, Response::HTTP_FORBIDDEN, $code, 'Forbidden', $isJson);
    }
}
