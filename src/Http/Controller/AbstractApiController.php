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

use Middag\Framework\Http\Controller\ApiResponses;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base API Controller.
 *
 * Forces JSON responses for all endpoints. Success answers carry
 * `{ success: true, data: mixed }`; an error is the framework's envelope,
 * `{ success: false, error: <code>, message: <text> }`, written by the
 * {@see ApiResponses} trait the framework's own API base uses, and a debug
 * member only when the request is marked as debug and the status is 5xx.
 *
 * The base carries no access step: no token step, no
 * `disableAuthentication()` and no `requiresAuthentication()`. A route
 * without `#[Auth]` requires login like a page route, and the framework's gate
 * refuses it with a 401. A webhook receiver or a token endpoint declares
 * `#[Auth(login: false)]` on its method and answers without a session or a
 * token; a POST to it also declares `#[Sesskey(require: false)]` or
 * `#[Csrf(disabled: true)]`. A web-service token is authenticated by the
 * Moodle authenticator, for the external services the product declares.
 *
 * @api
 */
abstract class AbstractApiController extends AbstractController
{
    use ApiResponses;

    /**
     * After the enrolment check: handle() resolves the context and sets up the page.
     *
     * @internal
     */
    final protected function completeRoute(): void
    {
        $this->handle();
    }

    /**
     * An API endpoint always answers JSON.
     */
    protected function isJson(): bool
    {
        return true;
    }

    /**
     * Return a JSON response with the `success` member.
     *
     * @param mixed $data   data to return; a non-array value goes under `data`
     * @param int   $status HTTP status code (default is 200)
     */
    protected function jsonResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $this->ensurePreHandled();

        $payload = is_array($data) ? $data : ['data' => $data];
        $payload['success'] ??= $status >= Response::HTTP_OK && $status < Response::HTTP_MULTIPLE_CHOICES;

        return parent::jsonResponse($payload, $status);
    }

    /**
     * An error page of an API endpoint is the JSON error envelope.
     */
    protected function errorPage(string $message, int $status = Response::HTTP_BAD_REQUEST): Response
    {
        return $this->errorResponse($message, $status);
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
     * Runs the page setup if it has not run yet.
     *
     * Mirrors the render() behavior of the base controller for endpoints that
     * return JSON directly: handle() resolves the context and sets up the
     * page before the response is sent.
     */
    private function ensurePreHandled(): void
    {
        if (!$this->handled) {
            // handle() and not preHandle(): the kernel ran preHandle()
            // before the action; this covers a JSON response built before
            // completeRoute() ran.
            $this->handle();
        }
    }
}
