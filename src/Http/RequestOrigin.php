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

use Middag\Moodle\Runtime\Kernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;

/**
 * The scheme, host and port of every request the adapter builds.
 *
 * They come from Moodle, never from the `Host` header or an `X-Forwarded-*`
 * header: the site is HTTPS when `is_https()` or `$CFG->sslproxy` says so, and
 * the host and port are those of `$CFG->wwwroot`. Behind `$CFG->reverseproxy`
 * the header can carry the internal name, and trusting a forwarded host would
 * reopen host poisoning, so the same-origin check and every absolute URL the
 * router generates use the `wwwroot` origin. The plugin entry
 * ({@see Kernel::request()}) and the native router
 * bridge apply the same rules.
 *
 * @internal
 */
final class RequestOrigin
{
    private function __construct() {}

    /**
     * The server parameters of the origin: `HTTPS` always, and the host
     * parameters when `wwwroot` names a host.
     *
     * @return array<string, int|string>
     */
    public static function serverParameters(): array
    {
        $wwwroot = self::wwwroot();
        $secure = self::isSecure($wwwroot);
        $server = ['HTTPS' => $secure ? 'on' : 'off'];

        if ($wwwroot !== null) {
            $server['HTTP_HOST'] = self::hostHeader($wwwroot);
            $server['SERVER_NAME'] = $wwwroot['host'];
            $server['SERVER_PORT'] = $wwwroot['port'] ?? ($secure ? 443 : 80);
        }

        return $server;
    }

    /**
     * The scheme, host and port of `$CFG->wwwroot`, without a path: the prefix
     * of an absolute URL that must never come from the `Host` header.
     */
    public static function origin(): string
    {
        $wwwroot = self::wwwroot();

        if ($wwwroot === null) {
            return '';
        }

        return ($wwwroot['scheme'] ?? 'https') . '://' . self::hostHeader($wwwroot);
    }

    /**
     * The path of `$CFG->wwwroot` with no trailing slash: empty for a site at
     * the root of its host, `/moodle` for a site in a subdirectory.
     */
    public static function sitePath(): string
    {
        $wwwroot = self::wwwroot();

        return rtrim((string) ($wwwroot['path'] ?? ''), '/');
    }

    /**
     * A URL path without the {@see self::sitePath()} in front, the form
     * `moodle_url` takes: it puts `wwwroot`, the subdirectory included, in
     * front of a path. A URL that is not a path under the site is unchanged.
     */
    public static function withoutSitePath(string $url): string
    {
        $sitePath = self::sitePath();

        return $sitePath !== '' && str_starts_with($url, $sitePath . '/') ? substr($url, \strlen($sitePath)) : $url;
    }

    /**
     * The routing context of the site: the scheme, host and port of
     * `$CFG->wwwroot` and the given base URL. Never the `Host` header and
     * never `$_SERVER['HTTPS']`.
     */
    public static function requestContext(string $baseUrl = ''): RequestContext
    {
        $server = self::serverParameters();
        $secure = ($server['HTTPS'] ?? 'off') === 'on';
        $port = (int) ($server['SERVER_PORT'] ?? ($secure ? 443 : 80));

        return new RequestContext(
            $baseUrl,
            'GET',
            (string) ($server['SERVER_NAME'] ?? 'localhost'),
            $secure ? 'https' : 'http',
            $secure ? 80 : $port,
            $secure ? $port : 443,
        );
    }

    /**
     * Give a request built from a PSR-7 request the origin of the site: the
     * server parameters and the `Host` header that `Request::getHost()` reads.
     */
    public static function apply(Request $request): void
    {
        $request->server->add(self::serverParameters());
        $wwwroot = self::wwwroot();

        if ($wwwroot !== null) {
            $request->headers->set('Host', self::hostHeader($wwwroot));
        }
    }

    /**
     * @param array{host: string, port?: int, scheme?: string} $wwwroot
     */
    private static function hostHeader(array $wwwroot): string
    {
        return $wwwroot['host'] . (isset($wwwroot['port']) ? ':' . $wwwroot['port'] : '');
    }

    /**
     * @return null|array{host: string, port?: int, scheme?: string, path?: string}
     */
    private static function wwwroot(): ?array
    {
        global $CFG;

        $parts = isset($CFG->wwwroot) && \is_string($CFG->wwwroot) ? parse_url($CFG->wwwroot) : false;

        if (!\is_array($parts) || !isset($parts['host'])) {
            return null;
        }

        return $parts;
    }

    /**
     * @param null|array{host: string, port?: int, scheme?: string} $wwwroot
     */
    private static function isSecure(?array $wwwroot): bool
    {
        global $CFG;

        if (!empty($CFG->sslproxy)) {
            return true;
        }

        if (\function_exists('is_https')) {
            return is_https();
        }

        return ($wwwroot['scheme'] ?? '') === 'https';
    }
}
