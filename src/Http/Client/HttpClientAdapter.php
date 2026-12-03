<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Client;

use Closure;
use core\files\curl_security_helper;
use core\files\curl_security_helper_base;
use core_useragent;
use InvalidArgumentException;
use JsonException;
use Middag\Moodle\Shared\Util\Debug;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * HTTP client adapter using Symfony HttpClient via PSR-18 bridge.
 *
 * Preserves the previous Guzzle-based API surface: get/post/put/patch/delete
 * return PSR-7 ResponseInterface on success, decoded JSON on error with
 * parseable body, or null on connection/parse failure.
 *
 * Outbound requests honour Moodle's network settings: the proxy from
 * $CFG->proxyhost/proxyport/proxytype (HTTP or SOCKS5)/proxyuser/proxypassword,
 * skipped only for URLs matched by $CFG->proxybypass (is_proxybypass()), never
 * for an environment no_proxy; without a Moodle proxy the standard proxy
 * environment variables apply, as libcurl does for Moodle's own curl class.
 * Only http and https URLs are sent; every destination, each redirect hop
 * included, must pass Moodle's cURL blocked hosts and allowed ports check
 * (\core\files\curl_security_helper) and the curl_security_helper of every
 * plugin that provides one, as Moodle's own curl class does. A refused
 * destination is traced and the call returns null, as for a connection failure.
 *
 * Consumers compose this class: wrap it or inject it into their own client.
 * It is final and not meant to be extended.
 *
 * @api
 */
final class HttpClientAdapter
{
    /** Redirect hops followed before the last 3xx response is returned as is. */
    public const int MAX_REDIRECTS = 20;

    private const array REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    private const array ALLOWED_SCHEMES = ['http', 'https'];

    /** Environment proxy schemes that resolve the target name on the proxy. */
    private const array NAME_RESOLVING_PROXY_SCHEMES = ['http', 'https', 'socks5h', 'socks4a'];

    /** Headers kept when a redirect hop leaves the original origin; every other header is dropped. */
    private const array CROSS_ORIGIN_HEADERS = ['User-Agent', 'Accept'];

    private Psr18Client $psrClient;

    /** @var array<string, string> */
    private array $defaultHeaders;

    /** Moodle's blocked hosts/ports checker; null runs no destination check. */
    private readonly ?curl_security_helper_base $securityHelper;

    /** Returns true for a URL that must skip the proxy (Moodle's proxybypass). */
    private readonly ?Closure $proxyBypass;

    /** Returns the plugins' security helpers (Moodle's curl_security_helper plugin callbacks). */
    private readonly ?Closure $pluginSecurityHelpers;

    /** Whether a Moodle proxy is configured ($CFG->proxyhost). */
    private bool $proxyConfigured = false;

    /** Whether the Moodle proxy is an HTTP proxy, which resolves destination names itself. */
    private bool $httpProxy = false;

    /**
     * @param string                           $baseUri               prefix for relative request URIs
     * @param null|curl_security_helper_base   $securityHelper        destination checker; defaults to Moodle's
     *                                                                \core\files\curl_security_helper when that
     *                                                                class is loadable
     * @param null|callable(string): bool      $proxyBypass           decides whether a URL skips the proxy; defaults
     *                                                                to Moodle's is_proxybypass() when defined
     * @param null|HttpClientInterface         $transport             Symfony transport; defaults to HttpClient::create()
     * @param null|callable(): iterable<mixed> $pluginSecurityHelpers returns the plugins' destination checkers, each
     *                                                                asked url_is_blocked() for every destination;
     *                                                                defaults to the result of every plugin's
     *                                                                curl_security_helper callback
     *                                                                (get_plugins_with_function()) when that
     *                                                                function is defined
     */
    public function __construct(
        private readonly string $baseUri = '',
        ?curl_security_helper_base $securityHelper = null,
        ?callable $proxyBypass = null,
        ?HttpClientInterface $transport = null,
        ?callable $pluginSecurityHelpers = null,
    ) {
        global $CFG;

        $config = [
            'timeout' => 30,
            'verify_peer' => true,
            'verify_host' => true,
            // Redirects are followed by request(), one hop at a time, so every
            // Location is checked against the scheme allow-list and Moodle's
            // blocked hosts/ports before it is fetched.
            'max_redirects' => 0,
        ];

        $proxy = $this->moodleProxyUrl($CFG ?? null);
        if ($proxy !== null) {
            $config['proxy'] = $proxy;
            // Only is_proxybypass() decides which URLs skip the Moodle proxy:
            // an empty no_proxy keeps the transport from falling back to the
            // no_proxy / NO_PROXY environment variables.
            $config['no_proxy'] = '';
            $this->proxyConfigured = true;
            $this->httpProxy = str_starts_with($proxy, 'http://');
        }

        if (!$securityHelper instanceof curl_security_helper_base && class_exists(curl_security_helper::class)) {
            $securityHelper = new curl_security_helper();
        }
        $this->securityHelper = $securityHelper;

        if ($proxyBypass === null && function_exists('is_proxybypass')) {
            $proxyBypass = 'is_proxybypass';
        }
        $this->proxyBypass = $proxyBypass === null ? null : Closure::fromCallable($proxyBypass);

        if ($pluginSecurityHelpers === null && function_exists('get_plugins_with_function')) {
            $pluginSecurityHelpers = $this->moodlePluginSecurityHelpers(...);
        }
        $this->pluginSecurityHelpers = $pluginSecurityHelpers === null ? null : Closure::fromCallable($pluginSecurityHelpers);

        $symfony = ($transport ?? HttpClient::create())->withOptions($config);
        $factory = new Psr17Factory();
        $this->psrClient = new Psr18Client($symfony, $factory, $factory);

        $this->defaultHeaders = [
            'User-Agent' => core_useragent::get_moodlebot_useragent(),
            'Accept' => 'application/json',
        ];
    }

    public function setHeader(string $key, string $value): self
    {
        $this->defaultHeaders[$key] = $value;

        return $this;
    }

    public function setAuthorizationBearer(string $token): self
    {
        return $this->setHeader('Authorization', 'Bearer ' . $token);
    }

    public function setContentType(string $contentType): self
    {
        return $this->setHeader('Content-Type', $contentType);
    }

    /**
     * Overrides the total request timeout (seconds), replacing the 30s default.
     * Use for slow upstreams (e.g. TTS synthesis).
     */
    public function setTimeout(int $seconds): self
    {
        $this->psrClient = $this->psrClient->withOptions(['timeout' => $seconds]);

        return $this;
    }

    public function get(string $uri, array $query = []): mixed
    {
        $target = $this->buildUri($uri, $query);

        return $this->request('GET', $target, null, null);
    }

    public function post(string $uri, array $data = [], bool $asJson = true): mixed
    {
        if ($asJson) {
            $body = json_encode($data, JSON_THROW_ON_ERROR);
            $contentType = 'application/json';
        } else {
            $body = http_build_query($data);
            $contentType = 'application/x-www-form-urlencoded';
        }

        return $this->request('POST', $this->buildUri($uri), $body, $contentType);
    }

    /**
     * Sends a multipart/form-data POST. Each entry of $data is an array with
     * `name` and `contents`, plus optional `filename` and `headers`; other
     * entries are skipped.
     *
     * @param array<int|string, mixed> $data
     *
     * @throws InvalidArgumentException when a part name, filename or part header
     *                                  holds CR, LF or NUL, or a part header name
     *                                  is not a token; nothing is sent and no
     *                                  stream in $data is read or closed
     */
    public function postMultipart(string $uri, array $data = []): mixed
    {
        $boundary = '----MIDDAG' . bin2hex(random_bytes(8));
        $body = $this->buildMultipart($data, $boundary);

        return $this->request('POST', $this->buildUri($uri), $body, 'multipart/form-data; boundary=' . $boundary);
    }

    public function put(string $uri, array $data = []): mixed
    {
        return $this->request('PUT', $this->buildUri($uri), json_encode($data, JSON_THROW_ON_ERROR), 'application/json');
    }

    public function patch(string $uri, array $data = []): mixed
    {
        return $this->request('PATCH', $this->buildUri($uri), json_encode($data, JSON_THROW_ON_ERROR), 'application/json');
    }

    public function delete(string $uri, array $query = []): mixed
    {
        return $this->request('DELETE', $this->buildUri($uri, $query), null, null);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUri(string $uri, array $query = []): string
    {
        $full = $this->baseUri !== '' && !$this->isAbsolute($uri) ? rtrim($this->baseUri, '/') . '/' . ltrim($uri, '/') : $uri;

        if ($query !== []) {
            $separator = str_contains($full, '?') ? '&' : '?';
            $full .= $separator . http_build_query($query);
        }

        return $full;
    }

    /**
     * Whether $uri is used as given instead of being joined to the base URI.
     *
     * An http or https URL (scheme matched case-insensitively) with a host is
     * absolute. A URI that starts with any other scheme followed by "://" (for
     * example ftp://, file:// or http:///path without a host) is also kept as
     * given, so request() refuses it through the scheme allow-list instead of
     * sending it to the base host as a path. Anything else, "httpbin/x"
     * included, is relative.
     */
    private function isAbsolute(string $uri): bool
    {
        $parts = parse_url($uri);
        if (is_array($parts) && isset($parts['scheme'], $parts['host']) && $parts['host'] !== ''
            && in_array(strtolower($parts['scheme']), self::ALLOWED_SCHEMES, true)) {
            return true;
        }

        // Another scheme with an authority marker: kept so it is refused, not prefixed.
        return preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $uri) === 1;
    }

    /**
     * Builds a multipart/form-data body (RFC 7578).
     *
     * The part name and filename are written as quoted-strings: a backslash or
     * a double quote in them is escaped with a backslash. A CR, LF or NUL in a
     * name, filename, part header name or part header value is refused, so a
     * caller-supplied value cannot end the header line and inject a header or
     * a part. A part header name must also be an RFC 9110 token.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException when a name, filename or part header is unsafe
     */
    private function buildMultipart(array $data, string $boundary): string
    {
        // First pass: validate and render every part header, so a refused
        // value throws before any caller stream is read or closed.
        $parts = [];
        foreach ($data as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (!isset($field['name'], $field['contents'])) {
                continue;
            }

            $headerLines = 'Content-Disposition: form-data; name="' . $this->multipartParameter($field['name'], 'name') . '"';

            if (isset($field['filename'])) {
                $headerLines .= '; filename="' . $this->multipartParameter($field['filename'], 'filename') . '"';
            }

            $headerLines .= "\r\n";

            if (isset($field['headers']) && is_array($field['headers'])) {
                foreach ($field['headers'] as $h => $v) {
                    $headerLines .= $this->multipartHeader($h, $v);
                }
            }

            $parts[] = [$headerLines, $field['contents']];
        }

        $body = '';
        foreach ($parts as [$headerLines, $contents]) {
            if (is_resource($contents)) {
                $stream = $contents;
                $contents = stream_get_contents($stream);
                fclose($stream);
            }

            $body .= "--{$boundary}\r\n" . $headerLines . "\r\n" . $contents . "\r\n";
        }

        return $body . "--{$boundary}--\r\n";
    }

    /**
     * Returns a Content-Disposition parameter value ready to sit between double
     * quotes: refuses CR, LF and NUL, escapes backslash and double quote.
     */
    private function multipartParameter(mixed $value, string $label): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('Multipart part %s must be a scalar value.', $label));
        }

        $value = (string) $value;
        $this->assertNoLineBreak($value, sprintf('Multipart part %s', $label));

        return addcslashes($value, '"\\');
    }

    /**
     * Returns one part header line. The name must be an RFC 9110 token and the
     * value must not hold CR, LF or NUL.
     */
    private function multipartHeader(int|string $name, mixed $value): string
    {
        $name = (string) $name;
        if (preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D', $name) !== 1) {
            throw new InvalidArgumentException('Multipart part header name must be an RFC 9110 token.');
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('Multipart part header "%s" value must be a scalar value.', $name));
        }

        $value = (string) $value;
        $this->assertNoLineBreak($value, sprintf('Multipart part header "%s" value', $name));

        return "{$name}: {$value}\r\n";
    }

    private function assertNoLineBreak(string $value, string $label): void
    {
        if (strpbrk($value, "\r\n\0") !== false) {
            throw new InvalidArgumentException($label . ' must not contain CR, LF or NUL.');
        }
    }

    /**
     * Sends the request and follows redirects by hand: each hop, the first one
     * included, must use http or https and pass Moodle's blocked hosts/ports
     * check and every plugin security helper, otherwise nothing is sent and null
     * is returned. A 303, or a 301 or 302 answering a POST, turns the next hop
     * into a body-less GET; any other redirect (a 307 or 308, or a 301 or 302
     * answering a PUT or PATCH) keeps the method and body. Once a hop leaves the
     * original scheme, host and port, only the User-Agent and Accept headers are
     * kept. A hop from https to http, and any hop that would still carry a
     * request body to another origin, are refused (traced, null). After
     * MAX_REDIRECTS hops the last 3xx response is returned as is.
     */
    private function request(string $method, string $uri, ?string $body, ?string $contentType): mixed
    {
        $headers = $this->defaultHeaders;
        if ($contentType !== null) {
            $headers = $this->withoutHeaders($headers, ['Content-Type']);
            $headers['Content-Type'] = $contentType;
        }

        $origin = $this->origin($uri);
        $hops = 0;

        while (true) {
            $client = $this->clientFor($method, $uri);
            if (!$client instanceof Psr18Client) {
                return null;
            }

            $request = $client->createRequest($method, $uri);
            foreach ($headers as $h => $v) {
                $request = $request->withHeader($h, $v);
            }

            if ($body !== null) {
                $request = $request->withBody($client->createStream($body));
            }

            try {
                $response = $client->sendRequest($request);
            } catch (ClientExceptionInterface $clientException) {
                Debug::trace(sprintf('HTTP Connection Error %s %s: ', $method, $uri) . $clientException->getMessage());

                return null;
            }

            $status = $response->getStatusCode();
            $location = $response->getHeaderLine('Location');

            if (!in_array($status, self::REDIRECT_STATUSES, true) || $location === '' || $hops >= self::MAX_REDIRECTS) {
                break;
            }

            $next = $this->resolveLocation($location, $uri);
            if ($next === null) {
                Debug::trace(sprintf('HTTP Redirect refused %s %s: unusable Location header', $method, $uri));

                return null;
            }

            ++$hops;

            if ($status === 303 || (in_array($status, [301, 302], true) && $method === 'POST')) {
                $method = $method === 'HEAD' ? 'HEAD' : 'GET';
                $body = null;
                $headers = $this->withoutHeaders($headers, ['Content-Type']);
            }

            if (strtolower((string) parse_url($uri, PHP_URL_SCHEME)) === 'https'
                && strtolower((string) parse_url($next, PHP_URL_SCHEME)) === 'http') {
                Debug::trace(sprintf('HTTP Redirect refused %s %s: https to http downgrade to %s', $method, $uri, $next));

                return null;
            }

            if ($this->origin($next) !== $origin) {
                // Whatever the status (307, 308, or a 301/302 answering a PUT
                // or PATCH), a hop that still carries a body never takes it to
                // another origin.
                if ($body !== null) {
                    Debug::trace(sprintf('HTTP Redirect refused %s %s: a request body would be re-sent to another origin (%s)', $method, $uri, $next));

                    return null;
                }

                $headers = $this->onlyHeaders($headers, self::CROSS_ORIGIN_HEADERS);
            }

            $uri = $next;
        }

        if ($status >= 400) {
            return $this->decodeOrResponse($response, $method, $uri);
        }

        return $response;
    }

    /**
     * Returns the client to send one hop with, or null (traced) when the
     * destination is refused by the scheme allow-list, Moodle's security helper
     * or a plugin security helper. A URL matched by the proxy bypass is sent
     * without the proxy. Every hop is pinned to the address the security helper
     * vetted, when the helper reports one, so a second DNS answer cannot move it
     * (an HTTP proxy resolves the name itself and ignores the pin; a direct or
     * SOCKS5 hop resolves locally and is held to it). Without a pin, a direct or
     * SOCKS5 hop to a DNS name is held to IPv4 when the helper resolved names
     * with its IPv4-only lookup: it reports resolve info, or it predates
     * get_resolve_info(). A hop that surely goes through a proxy from the
     * environment (no Moodle proxy) that resolves names itself (http, https,
     * no scheme, socks5h or socks4a) is neither pinned nor held to IPv4; a
     * SOCKS proxy that resolves locally (socks5, socks4) or an unknown scheme
     * keeps both, as Moodle's SOCKS5 proxy does.
     */
    private function clientFor(string $method, string $uri): ?Psr18Client
    {
        $scheme = strtolower((string) parse_url($uri, PHP_URL_SCHEME));
        $host = (string) parse_url($uri, PHP_URL_HOST);

        if (!in_array($scheme, self::ALLOWED_SCHEMES, true) || $host === '') {
            Debug::trace(sprintf('HTTP Destination refused %s %s: only http and https URLs with a host are allowed', $method, $uri));

            return null;
        }

        if ($this->securityHelper instanceof curl_security_helper_base && $this->securityHelper->url_is_blocked($uri)) {
            Debug::trace(sprintf("HTTP Destination refused %s %s: blocked by Moodle's cURL blocked hosts or allowed ports", $method, $uri));

            return null;
        }

        if ($this->blockedByPlugin($uri)) {
            Debug::trace(sprintf("HTTP Destination refused %s %s: blocked by a plugin's cURL security helper", $method, $uri));

            return null;
        }

        if (!$this->proxyConfigured && $this->environmentProxyResolvesNames($scheme, $host)) {
            return $this->psrClient;
        }

        $options = [];
        $viaHttpProxy = $this->httpProxy;

        if ($this->proxyConfigured && $this->proxyBypass instanceof Closure && ($this->proxyBypass)($uri)) {
            $options['no_proxy'] = '*';
            $viaHttpProxy = false;
        }

        $resolveInfo = $this->resolveInfo();
        $ip = $this->vettedAddress($host, $resolveInfo);
        if ($ip !== null) {
            $options['resolve'] = [$host => $ip];
        } elseif (!$viaHttpProxy && $resolveInfo !== [] && $this->checksIpv4Only($host)
            && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $options['extra'] = ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]];
        }

        return $options === [] ? $this->psrClient : $this->psrClient->withOptions($options);
    }

    /**
     * Whether any plugin security helper blocks $uri. A helper lookup or check
     * that throws refuses the destination; a value that is not a helper is
     * skipped.
     */
    private function blockedByPlugin(string $uri): bool
    {
        if (!$this->pluginSecurityHelpers instanceof Closure) {
            return false;
        }

        try {
            foreach (($this->pluginSecurityHelpers)() as $helper) {
                if (is_object($helper) && method_exists($helper, 'url_is_blocked') && $helper->url_is_blocked($uri)) {
                    return true;
                }
            }
        } catch (Throwable $throwable) {
            Debug::trace(sprintf('HTTP plugin security helper failed for %s: ', $uri) . $throwable->getMessage());

            return true;
        }

        return false;
    }

    /**
     * Moodle's plugin security helpers: the return value of every plugin's
     * curl_security_helper callback, as Moodle's own curl class collects them.
     *
     * @return list<mixed>
     */
    private function moodlePluginSecurityHelpers(): array
    {
        $helpers = [];
        foreach ((array) get_plugins_with_function('curl_security_helper') as $plugins) {
            foreach ((array) $plugins as $function) {
                if (is_callable($function)) {
                    $helpers[] = $function();
                }
            }
        }

        return $helpers;
    }

    /**
     * Whether a hop to $host goes through a proxy from the environment that
     * resolves the target name itself. The proxy is detected as Symfony's
     * HttpClientTrait::getProxyUrl() does: http_proxy (HTTP_PROXY on the CLI
     * only), then all_proxy / ALL_PROXY, overridden by https_proxy /
     * HTTPS_PROXY for an https URL. A host matched by no_proxy / NO_PROXY ("*",
     * the host itself or a parent domain) skips it, matched as libcurl does:
     * case-insensitive, one trailing dot removed from the host and from each
     * rule, a leading dot on a rule ignored. Only a proxy whose scheme resolves
     * names on the proxy counts: http, https, no scheme (libcurl takes it as
     * http), socks5h and socks4a; socks5, socks4 and any other scheme resolve
     * locally or are unknown, so the hop keeps the pin and the IPv4 hold. Any
     * doubt resolves toward false. Only consulted without a Moodle proxy.
     */
    private function environmentProxyResolvesNames(string $scheme, string $host): bool
    {
        $cliHttpProxy = in_array(PHP_SAPI, ['cli', 'phpdbg'], true) ? $_ENV['HTTP_PROXY'] ?? getenv('HTTP_PROXY', true) : false;
        $proxy = $_SERVER['http_proxy'] ?? (false !== $cliHttpProxy ? $cliHttpProxy : null) ?? $_SERVER['all_proxy'] ?? $_SERVER['ALL_PROXY'] ?? null;

        if ($scheme === 'https') {
            $proxy = $_SERVER['https_proxy'] ?? $_SERVER['HTTPS_PROXY'] ?? $proxy;
        }

        if (!is_string($proxy) || trim($proxy) === '') {
            return false;
        }

        $proxyScheme = preg_match('#^\s*([a-z][a-z0-9+.-]*)://#i', $proxy, $matches) === 1 ? strtolower($matches[1]) : 'http';
        if (!in_array($proxyScheme, self::NAME_RESOLVING_PROXY_SCHEMES, true)) {
            return false;
        }

        $noProxy = $_SERVER['no_proxy'] ?? $_SERVER['NO_PROXY'] ?? '';
        $rules = is_string($noProxy) && $noProxy !== '' ? (preg_split('/[\s,]+/', $noProxy, -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
        $host = $this->withoutTrailingDot(strtolower($host));

        foreach ($rules as $rule) {
            $rule = $this->withoutTrailingDot(ltrim(strtolower($rule), '.'));
            if ($rule === '*' || $rule === '' || $host === $rule || str_ends_with($host, '.' . $rule)) {
                return false;
            }
        }

        return true;
    }

    /**
     * $name without one trailing dot, as libcurl compares names for no_proxy.
     */
    private function withoutTrailingDot(string $name): string
    {
        return str_ends_with($name, '.') ? substr($name, 0, -1) : $name;
    }

    /**
     * Whether $host is a DNS name that an enabled security helper vetted, so
     * only its IPv4 addresses were checked (the helper resolves with
     * gethostbynamel()).
     */
    private function checksIpv4Only(string $host): bool
    {
        if (!$this->securityHelper instanceof curl_security_helper_base || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        if (method_exists($this->securityHelper, 'is_enabled')) {
            try {
                return (bool) $this->securityHelper->is_enabled();
            } catch (Throwable) {
                return true;
            }
        }

        return true;
    }

    /**
     * What Moodle's security helper reports on its last check
     * (curl_security_helper::get_resolve_info(), one "host:port:ip" entry per
     * vetted address; [] when it resolved nothing, as without IP rules), or
     * null when there is no helper, it predates get_resolve_info() or the call
     * fails.
     *
     * @return null|array<mixed>
     */
    private function resolveInfo(): ?array
    {
        if (!$this->securityHelper instanceof curl_security_helper_base || !method_exists($this->securityHelper, 'get_resolve_info')) {
            return null;
        }

        try {
            return (array) $this->securityHelper->get_resolve_info();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The first address the security helper allowed for $host in $entries (see
     * resolveInfo()), or null when it reports none. An entry holding a
     * CURLOPT_RESOLVE address list ("host:port:ip1,ip2") is also read,
     * defensively, as its first address.
     *
     * @param null|array<mixed> $entries
     */
    private function vettedAddress(string $host, ?array $entries): ?string
    {
        if ($entries === null || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        foreach ($entries as $entry) {
            $parts = explode(':', (string) $entry, 3);
            if (count($parts) === 3 && strcasecmp($parts[0], $host) === 0) {
                $ip = trim(explode(',', $parts[2])[0]);

                return $ip === '' ? null : $ip;
            }
        }

        return null;
    }

    /**
     * Builds the Symfony proxy URL from Moodle's proxyhost, proxyport,
     * proxytype (HTTP or SOCKS5) and proxyuser/proxypassword, or null when no
     * proxy host is set.
     */
    private function moodleProxyUrl(?object $cfg): ?string
    {
        if ($cfg === null || empty($cfg->proxyhost)) {
            return null;
        }

        $scheme = strtoupper((string) ($cfg->proxytype ?? 'HTTP')) === 'SOCKS5' ? 'socks5' : 'http';

        $proxy = (string) $cfg->proxyhost;
        if (!empty($cfg->proxyport)) {
            $proxy .= ':' . $cfg->proxyport;
        }

        if (!empty($cfg->proxyuser) && !empty($cfg->proxypassword)) {
            $proxy = rawurlencode((string) $cfg->proxyuser) . ':' . rawurlencode((string) $cfg->proxypassword) . '@' . $proxy;
        }

        return $scheme . '://' . $proxy;
    }

    /**
     * Resolves a Location header against the URL that returned it (RFC 3986
     * section 5.2), or returns null when it cannot be resolved.
     */
    private function resolveLocation(string $location, string $base): ?string
    {
        if (strpbrk($location, "\r\n\0") !== false) {
            return null;
        }

        if (preg_match('#^[A-Za-z][A-Za-z0-9+.-]*:#', $location) === 1) {
            return $location;
        }

        $b = parse_url($base);
        if ($b === false || !isset($b['scheme'], $b['host'])) {
            return null;
        }

        $authority = $b['host'];
        if (str_contains($authority, ':')) {
            $authority = '[' . trim($authority, '[]') . ']';
        }
        if (isset($b['port'])) {
            $authority .= ':' . $b['port'];
        }

        if (str_starts_with($location, '//')) {
            return $b['scheme'] . ':' . $location;
        }

        $prefix = $b['scheme'] . '://' . $authority;
        $basePath = $b['path'] ?? '';

        if ($location === '') {
            return $base;
        }

        $fragmentPos = strpos($location, '#');
        if ($fragmentPos !== false) {
            $location = substr($location, 0, $fragmentPos);
        }

        if (str_starts_with($location, '?')) {
            return $prefix . ($basePath === '' ? '/' : $basePath) . $location;
        }

        $queryPos = strpos($location, '?');
        $path = $queryPos === false ? $location : substr($location, 0, $queryPos);
        $query = $queryPos === false ? '' : substr($location, $queryPos);

        if ($path === '') {
            $path = $basePath === '' ? '/' : $basePath;
        } elseif (!str_starts_with($path, '/')) {
            $dir = $basePath === '' ? '/' : substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
            $path = $dir . $path;
        }

        return $prefix . $this->removeDotSegments($path) . $query;
    }

    private function removeDotSegments(string $path): string
    {
        $output = [];
        $segments = explode('/', $path);
        $last = count($segments) - 1;

        foreach ($segments as $i => $segment) {
            if ($segment === '.' || $segment === '..') {
                if ($segment === '..' && count($output) > 1) {
                    array_pop($output);
                }
                if ($i === $last) {
                    $output[] = '';
                }

                continue;
            }

            $output[] = $segment;
        }

        $result = implode('/', $output);

        return str_starts_with($result, '/') ? $result : '/' . $result;
    }

    /**
     * Scheme, host and effective port of a URL, lower-cased.
     */
    private function origin(string $uri): string
    {
        $parts = parse_url($uri) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : ($scheme === 'http' ? 80 : 0));

        return $scheme . '://' . strtolower($parts['host'] ?? '') . ':' . $port;
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $names
     *
     * @return array<string, string>
     */
    private function withoutHeaders(array $headers, array $names): array
    {
        foreach (array_keys($headers) as $key) {
            foreach ($names as $name) {
                if (strcasecmp($key, $name) === 0) {
                    unset($headers[$key]);
                }
            }
        }

        return $headers;
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $names
     *
     * @return array<string, string>
     */
    private function onlyHeaders(array $headers, array $names): array
    {
        foreach (array_keys($headers) as $key) {
            $kept = false;
            foreach ($names as $name) {
                if (strcasecmp($key, $name) === 0) {
                    $kept = true;
                }
            }
            if (!$kept) {
                unset($headers[$key]);
            }
        }

        return $headers;
    }

    private function decodeOrResponse(ResponseInterface $response, string $method, string $uri): mixed
    {
        $content = (string) $response->getBody();

        try {
            return json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            Debug::trace(sprintf('HTTP Error %s %s: HTTP %d', $method, $uri, $response->getStatusCode()));

            return $response;
        }
    }
}
