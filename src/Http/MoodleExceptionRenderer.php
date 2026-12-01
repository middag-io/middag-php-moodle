<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http;

use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use Middag\Framework\Http\Contract\ExceptionRendererInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Exception renderer that answers Moodle access refusals with a client error.
 *
 * Moodle's access checks (`require_capability()`, `require_login()`) throw
 * `moodle_exception` subclasses that the framework kernel does not know, so
 * they would surface as a generic 500. This renderer maps them to the status
 * the refusal means and delegates body construction to the wrapped renderer:
 *
 *  - a missing capability answers 403 with the code `forbidden`;
 *  - a failed login requirement answers 401 with the code `unauthenticated`.
 *
 * Everything else is passed through unchanged, so the wrapped renderer keeps
 * deciding the response for every other error.
 *
 * @internal
 */
final readonly class MoodleExceptionRenderer implements ExceptionRendererInterface
{
    public function __construct(private ExceptionRendererInterface $inner) {}

    public function render(
        Throwable $throwable,
        Request $request,
        int $statusCode,
        string $errorCode,
        string $message,
        bool $isJson,
    ): Response {
        if ($throwable instanceof required_capability_exception) {
            return $this->inner->render($throwable, $request, Response::HTTP_FORBIDDEN, 'forbidden', 'Forbidden', $isJson);
        }

        if ($throwable instanceof require_login_exception) {
            return $this->inner->render($throwable, $request, Response::HTTP_UNAUTHORIZED, 'unauthenticated', 'Unauthorized', $isJson);
        }

        return $this->inner->render($throwable, $request, $statusCode, $errorCode, $message, $isJson);
    }
}
