<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http;

use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Moodle\Logging\ErrorLogLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a response through PHP's output functions after Moodle has already
 * queued headers of its own.
 *
 * Symfony's `Response::send()` appends every header but `Content-Type`, so a
 * response sent with it next to Moodle's queued `Cache-Control` carries two of
 * them, and a ranged download is announced with `Accept-Ranges: none` beside
 * `bytes`. This emitter follows the host rule instead:
 *
 * - the first value of each header replaces what Moodle queued under that
 *   name and later values append; a header the response does not carry stays;
 * - `Set-Cookie` always appends, so Moodle's session cookie is never replaced;
 * - a `no-store` that Moodle queued stays in the `Cache-Control` that goes out,
 *   and `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and
 *   `Content-Security-Policy` that Moodle queued are never replaced (a
 *   different value of the response is logged);
 * - with the headers already sent it sends no status, header or cookie, still
 *   sends the body and logs one warning with the file and line;
 * - the body goes out through `sendContent()`, so a stream streams;
 * - it never calls `send()`, `fastcgi_finish_request()` or `flush()`: Moodle
 *   runs its shutdown work and closes the session after the plugin returns.
 *
 * @api
 */
final readonly class MoodleResponseEmitter implements ResponseEmitterInterface
{
    /** Headers Moodle queues to protect the site; a response never replaces them. */
    private const array PROTECTED_HEADERS = [
        'x-frame-options',
        'x-content-type-options',
        'referrer-policy',
        'content-security-policy',
    ];

    private LoggerInterface $logger;

    /**
     * @param null|LoggerInterface $logger the kernel's error logger, never `MoodleLogger`, which echoes through `debugging()`
     */
    public function __construct(?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? ErrorLogLogger::filtered();
    }

    public function emit(Response $response): void
    {
        $file = '';
        $line = 0;

        if (headers_sent($file, $line)) {
            $this->logger->warning('The headers were already sent at {file}:{line}; the status, headers and cookies of the response were not sent.', [
                'file' => $file,
                'line' => $line,
            ]);
        } else {
            http_response_code($response->getStatusCode());
            $this->sendHeaders($response);
        }

        $response->sendContent();
    }

    private function sendHeaders(Response $response): void
    {
        $queued = $this->queued();

        foreach ($response->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            $values = array_map(static fn (?string $value): string => (string) $value, array_values($values));
            $key = strtolower((string) $name);

            if (\in_array($key, self::PROTECTED_HEADERS, true) && isset($queued[$key])) {
                if ($values !== $queued[$key]) {
                    $this->logger->warning('The response carried a different "{header}" than the one Moodle queued; the site value was kept.', [
                        'header' => $name,
                    ]);
                }

                continue;
            }

            if ($key === 'cache-control' && $values !== [] && $this->forbidsStoring($queued[$key] ?? []) && !str_contains(strtolower($values[0]), 'no-store')) {
                $values[0] .= ', no-store';
            }

            foreach ($values as $index => $value) {
                header($name . ': ' . $value, $index === 0);
            }
        }

        foreach ($response->headers->getCookies() as $cookie) {
            header('Set-Cookie: ' . $cookie, false);
        }
    }

    /**
     * The headers Moodle queued, by lower-case name.
     *
     * @return array<string, list<string>>
     */
    private function queued(): array
    {
        $queued = [];

        foreach (headers_list() as $header) {
            [$name, $value] = array_pad(explode(':', $header, 2), 2, '');
            $queued[strtolower(trim($name))][] = trim($value);
        }

        return $queued;
    }

    /**
     * @param list<string> $queuedCacheControl
     */
    private function forbidsStoring(array $queuedCacheControl): bool
    {
        foreach ($queuedCacheControl as $value) {
            if (str_contains(strtolower($value), 'no-store')) {
                return true;
            }
        }

        return false;
    }
}
