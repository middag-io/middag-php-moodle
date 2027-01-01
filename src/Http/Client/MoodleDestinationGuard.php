<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Client;

use Closure;
use core\files\curl_security_helper;
use core\files\curl_security_helper_base;
use Middag\Framework\Http\Client\DefaultDestinationGuard;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Framework\Http\Client\ProxyResolvingDestinationGuardInterface;
use Middag\Moodle\Exception\MoodleTransportException;
use Throwable;

/**
 * Moodle's decision about where an outgoing request may connect.
 *
 * {@see GuardedHttpClient} asks it before the first request and before every
 * redirect hop. On each hop {@see self::pin()} asks Moodle's
 * `curl_security_helper::url_is_blocked()` for the URL, then the
 * `curl_security_helper` of every plugin that provides one, as Moodle's own
 * `curl` class does; a blocked URL, or a plugin helper that fails, throws
 * {@see MoodleTransportException}.
 *
 * The address returned for a host name was itself checked: it is the first
 * address `get_resolve_info()` reports for the host after the check, or, when
 * the helper reports none, every address the DNS seam answers is checked again
 * as an IP literal URL and the first one is returned. The client pins it
 * through `resolve`, so DNS is not asked a second time after the check.
 *
 * An address that is not public ({@see DefaultDestinationGuard::isPublic()}) is
 * refused too, whatever the list of the site says.
 *
 * With `$CFG->proxyhost` set and the host outside `$CFG->proxybypass`, the
 * proxy resolves the name: the URL is checked but there is no address to pin,
 * so the empty string is returned (the client, with its proxy active, never
 * uses it; a client without that proxy refuses it). The connected address is
 * then accepted only when it is the proxy's own, which the client matches
 * against {@see self::resolveProxy()}; any other address is refused. A proxy,
 * given by name or as an IP literal, at a link-local, cloud metadata, multicast
 * or unspecified address is refused; a private or loopback proxy is allowed.
 *
 * Without a proxy in play {@see self::assertConnected()} accepts only an
 * address {@see self::pin()} returned for the host of the URL.
 *
 * The proxy and its bypass list come from the same `$CFG` for the guard and for
 * the client ({@see self::clientOptions()}), so both decide alike whether a
 * URL is proxied. A SOCKS5 proxy is `socks5h://`, so the proxy, not curl,
 * resolves a name that is not pinned. A `proxybypass` entry is matched the way
 * the transport matches `no_proxy` (not as `is_proxybypass()` does): it covers
 * the host and every subdomain, `*.example.com` also covers `example.com`, and
 * `*` covers every host. A subnet entry is not passed on: such a URL goes
 * through the proxy.
 *
 * @internal bound by `MoodleBootstrap::configure()`; a plugin that needs another
 *           policy writes its own guard and its own binding
 */
final class MoodleDestinationGuard implements ProxyResolvingDestinationGuardInterface
{
    private const array ALLOWED_SCHEMES = ['http', 'https'];

    /** Most addresses kept per host; the oldest goes first. */
    private const int MAX_PINS_PER_HOST = 8;

    /**
     * The ranges no proxy can sit at: link-local (cloud metadata included), the
     * AWS IPv6 metadata address, unspecified, multicast and broadcast. A private
     * or loopback proxy is allowed.
     *
     * @var list<string>
     */
    private const array PROXY_REFUSED = [
        '0.0.0.0/8', '169.254.0.0/16', '224.0.0.0/4', '255.255.255.255/32',
        // Cloud metadata outside the link-local range: Alibaba Cloud and the
        // Azure wire server.
        '100.100.100.200/32', '168.63.129.16/32',
        '::/128', 'fe80::/10', 'ff00::/8',
        // IPv6 metadata of AWS, Google Cloud and Oracle Cloud.
        'fd00:ec2::254/128', 'fd20:ce::254/128', 'fd00:c1::a9fe:a9fe/128',
    ];

    /**
     * IPv6 ranges that carry an IPv4 address at one place, with the byte
     * offset of that address: IPv4-mapped, the NAT64 well-known prefix
     * (RFC 6052, /96 only), 6to4 (RFC 3056), and IPv4-compatible.
     */
    private const array EMBEDDED_IPV4 = [
        ['::ffff:0:0', 96, 12],
        ['64:ff9b::', 96, 12],
        ['2002::', 16, 2],
        ['::', 96, 12],
    ];

    /**
     * The NAT64 local-use range (RFC 8215), where the operator picks the
     * prefix length, and the bytes of the IPv4 address in each layout of
     * RFC 6052 section 2.2 that fits in it (byte 8 is the reserved "u" octet).
     */
    private const string NAT64_LOCAL_USE = '64:ff9b:1::';

    private const array NAT64_LAYOUTS = [
        48 => [6, 7, 9, 10],
        56 => [7, 9, 10, 11],
        64 => [9, 10, 11, 12],
        96 => [12, 13, 14, 15],
    ];

    private readonly ?string $proxy;

    private readonly ?string $proxyHost;

    private readonly string $noProxy;

    private readonly bool $proxyAuth;

    /**
     * The binary addresses pin() returned, by host key, at most
     * MAX_PINS_PER_HOST each. Every one passed Moodle's check, so two
     * requests in flight to one host may connect to different answers.
     *
     * @var array<string, array<string, true>>
     */
    private array $pinned = [];

    /**
     * @param curl_security_helper_base              $securityHelper Moodle's blocked hosts and allowed ports check
     * @param Closure(): iterable<mixed>             $pluginHelpers  the plugins' `curl_security_helper` objects
     * @param Closure(string): (array<mixed>|string) $resolver       DNS seam: the addresses of a host name
     * @param null|object                            $cfg            Moodle's `$CFG`: `proxyhost`, `proxyport`, `proxytype`, `proxyuser`, `proxypassword`, `proxybypass`
     */
    public function __construct(
        private readonly curl_security_helper_base $securityHelper,
        private readonly Closure $pluginHelpers,
        private readonly Closure $resolver,
        ?object $cfg = null,
    ) {
        $this->proxy = $this->proxyUrl($cfg);
        $this->proxyHost = $this->proxy === null ? null : $this->hostOf($this->proxy);
        $this->noProxy = $this->proxy === null ? '' : $this->noProxyList($cfg);
        $this->proxyAuth = $this->proxy !== null && !empty($cfg->proxyuser) && !empty($cfg->proxypassword);
    }

    /**
     * The guard of this Moodle site: its own `curl_security_helper`, the
     * plugins' helpers, the system resolver and `$CFG`.
     */
    public static function fromMoodle(): self
    {
        global $CFG;

        if (!class_exists(curl_security_helper::class)) {
            throw new MoodleTransportException("Moodle's curl_security_helper is not available: no outgoing request is allowed.");
        }

        return new self(
            new curl_security_helper(),
            static function (): array {
                $helpers = [];

                foreach ((array) get_plugins_with_function('curl_security_helper') as $plugins) {
                    foreach ((array) $plugins as $function) {
                        if (is_callable($function)) {
                            $helpers[] = $function();
                        }
                    }
                }

                return $helpers;
            },
            self::systemResolver(...),
            is_object($CFG ?? null) ? $CFG : null,
        );
    }

    /**
     * The `proxy` and `no_proxy` options the client must be built with, so the
     * client and this guard agree on which URL is proxied. Without a proxy,
     * `no_proxy` is `*`, which also keeps the environment's proxy variables out.
     *
     * With proxy credentials, `CURLOPT_PROXYAUTH` offers Basic and NTLM, as
     * Moodle's own `curl` class does; a transport other than curl ignores it
     * and only Basic is sent.
     *
     * @return array{proxy?: string, no_proxy: string, extra?: array{curl: array<int, int>}}
     */
    public function clientOptions(): array
    {
        if ($this->proxy === null) {
            return ['no_proxy' => '*'];
        }

        $options = ['proxy' => $this->proxy, 'no_proxy' => $this->noProxy];

        if ($this->proxyAuth && defined('CURLOPT_PROXYAUTH')) {
            $options['extra'] = ['curl' => [CURLOPT_PROXYAUTH => CURLAUTH_BASIC | CURLAUTH_NTLM]];
        }

        return $options;
    }

    public function pin(string $host, string $url): string
    {
        $host = $this->hostKey($host);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($host === '' || !in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            throw new MoodleTransportException(sprintf('Only http and https URLs with a host are allowed, "%s" is refused.', $url));
        }

        $url = $this->withoutTrailingDot($url);
        $this->assertAllowed($url);

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->assertPublic($host, $url);
            $this->remember($host, $host);

            return $host;
        }

        if ($this->isProxied($host)) {
            // The proxy resolves the name: the URL was checked, there is no address to pin.
            return '';
        }

        $ip = $this->checkedAddress($host, $url);
        $this->assertPublic($ip, $url);
        $this->remember($host, $ip);

        return $ip;
    }

    public function resolveProxy(string $host): array
    {
        $host = strtolower(rtrim(trim($host, "[] \t\n\r\0\x0B"), '.'));

        if ($this->proxyHost === null || $host !== $this->proxyHost) {
            throw new MoodleTransportException(sprintf('"%s" is not the proxy of this Moodle site.', $host));
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->addresses(($this->resolver)($host));

        if ($addresses === []) {
            throw new MoodleTransportException(sprintf('Could not resolve the proxy host "%s".', $host));
        }

        foreach ($addresses as $ip) {
            if (!$this->isPossibleProxyAddress($ip)) {
                throw new MoodleTransportException(sprintf('The proxy host "%s" is at a link-local, metadata, multicast or unspecified address and is refused.', $host));
            }
        }

        return $addresses;
    }

    public function assertConnected(string $ip, string $url): void
    {
        $ip = trim($ip, '[]');
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);

        if ($packed === false) {
            throw new MoodleTransportException(sprintf('The connected address "%s" is not an IP address, refused for "%s".', $ip, $url));
        }

        $host = $this->hostKey((string) parse_url($url, PHP_URL_HOST));

        if ($this->isProxied($host)) {
            // Only the proxy's own address is accepted, and the client accepts that one before asking.
            throw new MoodleTransportException(sprintf('The connected address "%s" is not the proxy\'s, refused for "%s".', $ip, $url));
        }

        if (!isset($this->pinned[$host][$packed])) {
            throw new MoodleTransportException(sprintf('The connected address "%s" is not the address checked for "%s".', $ip, $url));
        }
    }

    /**
     * The list of the site is what its administrator wrote, and the one of a new
     * site has no private range of IPv6. So the ranges of the framework hold too.
     */
    private function assertPublic(string $ip, string $url): void
    {
        if (!DefaultDestinationGuard::isPublic($ip)) {
            throw new MoodleTransportException(sprintf('The address of "%s" is not a public one, and is refused.', $url));
        }
    }

    /**
     * Moodle's check, then every plugin's: a refusal or a failing helper throws.
     */
    private function assertAllowed(string $url): void
    {
        if ($this->securityHelper->url_is_blocked($url)) {
            throw new MoodleTransportException(sprintf('"%s" is blocked by Moodle\'s cURL blocked hosts or allowed ports.', $url));
        }

        try {
            foreach (($this->pluginHelpers)() as $helper) {
                if (!is_object($helper) || !method_exists($helper, 'url_is_blocked')) {
                    continue;
                }

                if ($helper->url_is_blocked($url)) {
                    throw new MoodleTransportException(sprintf('"%s" is blocked by a plugin\'s cURL security helper.', $url));
                }
            }
        } catch (MoodleTransportException $refused) {
            throw $refused;
        } catch (Throwable $throwable) {
            throw new MoodleTransportException(sprintf('A plugin\'s cURL security helper failed for "%s".', $url), 0, $throwable);
        }
    }

    /**
     * The address the check itself saw for the host, or, without one, a DNS
     * answer whose every address passes Moodle's check as a literal URL.
     */
    private function checkedAddress(string $host, string $url): string
    {
        $reported = $this->reportedAddress($host);

        if ($reported !== null) {
            return $reported;
        }

        $addresses = $this->addresses(($this->resolver)($host));

        if ($addresses === []) {
            throw new MoodleTransportException(sprintf('Could not resolve host "%s" for "%s".', $host, $url));
        }

        // One blocked address in the answer is enough to refuse the host.
        foreach ($addresses as $ip) {
            $literal = $this->withHost($url, $ip);

            if (!DefaultDestinationGuard::isPublic($ip) || $this->securityHelper->url_is_blocked($literal)) {
                throw new MoodleTransportException(sprintf('Host "%s" resolves to an address that is not public or is blocked by Moodle\'s cURL blocked hosts, refused for "%s".', $host, $url));
            }
        }

        return $addresses[0];
    }

    /**
     * The first address of the helper's `get_resolve_info()` entry for the host.
     */
    private function reportedAddress(string $host): ?string
    {
        if (!method_exists($this->securityHelper, 'get_resolve_info')) {
            return null;
        }

        foreach ((array) $this->securityHelper->get_resolve_info() as $entry) {
            $parts = explode(':', (string) $entry, 3);

            if (count($parts) !== 3 || strcasecmp(rtrim($parts[0], '.'), $host) !== 0) {
                continue;
            }

            $ip = trim(explode(',', $parts[2])[0], " []\t");

            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return null;
    }

    private function remember(string $host, string $ip): void
    {
        $packed = (string) inet_pton($ip);
        $pins = $this->pinned[$host] ?? [];
        unset($pins[$packed]);
        $pins[$packed] = true;

        $this->pinned[$host] = \count($pins) > self::MAX_PINS_PER_HOST
            ? \array_slice($pins, -self::MAX_PINS_PER_HOST, null, true)
            : $pins;
    }

    /**
     * The lower-cased host without brackets and trailing dot; an IP literal in
     * its canonical form, so `2001:DB8:0::1` and `2001:db8::1` are one host.
     */
    private function hostKey(string $host): string
    {
        $host = strtolower(rtrim(trim($host, "[] \t\n\r\0\x0B"), '.'));

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return (string) inet_ntop((string) inet_pton($host));
        }

        return $host;
    }

    /**
     * The URL with the trailing dot of its host removed, so the helpers see the
     * host they would see without it (`example.com.` is `example.com`).
     */
    private function withoutTrailingDot(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || !str_ends_with($host, '.') || str_starts_with($host, '[')) {
            return $url;
        }

        return (string) preg_replace('#^([a-z][a-z0-9+.-]*://(?:[^/?\#@]*@)?)' . preg_quote($host, '#') . '(?=[:/?\#]|$)#i', '${1}' . rtrim($host, '.'), $url, 1);
    }

    /**
     * Whether the client sends a request to this host through the proxy: the
     * same rule as the transport's `no_proxy`.
     */
    private function isProxied(string $host): bool
    {
        if ($this->proxy === null) {
            return false;
        }

        foreach (explode(',', $this->noProxy) as $entry) {
            $entry = strtolower(trim($entry));

            if ($entry === '*') {
                return false;
            }

            $entry = ltrim($entry, '.');

            if ($entry !== '' && ($host === $entry || str_ends_with($host, '.' . $entry))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the address is outside {@see self::PROXY_REFUSED}; an IPv6
     * address in one of the {@see self::EMBEDDED_IPV4} ranges is read as the
     * IPv4 address it carries.
     */
    private function isPossibleProxyAddress(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        $candidates = [$packed];

        if (strlen($packed) === 16) {
            $carried = $this->embeddedIpv4($packed);
            $candidates = $carried === [] ? [$packed] : $carried;
        }

        foreach ($candidates as $candidate) {
            foreach (self::PROXY_REFUSED as $cidr) {
                [$net, $bits] = explode('/', $cidr);
                $netPacked = (string) inet_pton($net);

                if (strlen($netPacked) === strlen($candidate) && $this->inRange($candidate, $netPacked, (int) $bits)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * The IPv4 addresses a 16-byte address may carry, or an empty list when it
     * carries none: the one address of an {@see self::EMBEDDED_IPV4} range,
     * or, in the NAT64 local-use range, the address of every layout of
     * {@see self::NAT64_LAYOUTS} the address fits. A layout fits when its "u"
     * octet and the suffix after the IPv4 bytes are zero, as RFC 6052
     * requires; /96 always fits. An all-zero reading is dropped when another
     * reading is not. A non-zero "u" octet breaks RFC 6052 in every layout,
     * /96 included, and a translator that ignores it maps by a reading this
     * method cannot know: such an address reads as 0.0.0.0, which is
     * refused. The caller refuses the address when any of them is refused,
     * so the operator's prefix length need not be known.
     * `::` and `::1` are not IPv4-compatible addresses: they stay IPv6
     * (unspecified, loopback).
     *
     * @return list<string>
     */
    private function embeddedIpv4(string $packed): array
    {
        if ($this->inRange($packed, (string) inet_pton(self::NAT64_LOCAL_USE), 48)) {
            if ($packed[8] !== "\0") {
                return ["\0\0\0\0"];
            }

            $carried = [];

            foreach (self::NAT64_LAYOUTS as $length => $bytes) {
                $suffix = substr($packed, $bytes[3] + 1);

                if ($length !== 96 && trim($suffix, "\0") !== '') {
                    continue;
                }

                $carried[] = implode('', array_map(static fn (int $byte): string => $packed[$byte], $bytes));
            }

            // An all-zero IPv4 address is no address a NAT64 maps to: it is
            // the reading of a layout the address does not use, unless every
            // layout reads it, and then 0.0.0.0 is refused.
            $mapped = array_values(array_filter($carried, static fn (string $ipv4): bool => $ipv4 !== "\0\0\0\0"));

            return $mapped === [] ? $carried : $mapped;
        }

        foreach (self::EMBEDDED_IPV4 as [$net, $bits, $offset]) {
            if (!$this->inRange($packed, (string) inet_pton($net), $bits)) {
                continue;
            }

            $ipv4 = substr($packed, $offset, 4);

            if ($net === '::' && str_starts_with($ipv4, "\0\0\0")) {
                return [];
            }

            return [$ipv4];
        }

        return [];
    }

    private function inRange(string $packed, string $net, int $bits): bool
    {
        $bytes = intdiv($bits, 8);

        if (substr($packed, 0, $bytes) !== substr($net, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }

    /**
     * @return list<string>
     */
    private function addresses(mixed $answer): array
    {
        return array_values(array_filter((array) $answer, static fn ($ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false));
    }

    private function withHost(string $url, string $ip): string
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? 'http');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $host = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;

        return $scheme . '://' . $host . ':' . $port . ($parts['path'] ?? '/');
    }

    private function hostOf(string $proxy): ?string
    {
        $host = parse_url($proxy, PHP_URL_HOST);

        // The fully qualified form (`proxy.example.`) is the same host as the
        // relative one: resolveProxy() compares without the trailing dot.
        return is_string($host) && $host !== '' ? strtolower(rtrim(trim($host, '[]'), '.')) : null;
    }

    private function proxyUrl(?object $cfg): ?string
    {
        if ($cfg === null || empty($cfg->proxyhost)) {
            return null;
        }

        $scheme = ($cfg->proxytype ?? 'HTTP') === 'SOCKS5' ? 'socks5h' : 'http';
        $host = (string) $cfg->proxyhost;
        $proxy = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? '[' . $host . ']' : $host;

        if (!empty($cfg->proxyport)) {
            $proxy .= ':' . $cfg->proxyport;
        }

        if (!empty($cfg->proxyuser) && !empty($cfg->proxypassword)) {
            $proxy = rawurlencode((string) $cfg->proxyuser) . ':' . rawurlencode((string) $cfg->proxypassword) . '@' . $proxy;
        }

        return $scheme . '://' . $proxy;
    }

    /**
     * `$CFG->proxybypass` as a `no_proxy` list: hosts and domain suffixes only.
     */
    private function noProxyList(?object $cfg): string
    {
        $entries = [];

        foreach (preg_split('/[\s,]+/', (string) ($cfg->proxybypass ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $entry = strtolower($entry);

            if (str_contains($entry, '/')) {
                continue;
            }

            if (str_starts_with($entry, '*.')) {
                $entry = substr($entry, 1);
            }

            $entries[] = $entry;
        }

        return implode(',', $entries);
    }

    /**
     * @return list<string>
     */
    private static function systemResolver(string $host): array
    {
        $addresses = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return $addresses;
    }
}
