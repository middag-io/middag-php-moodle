<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Client\Fixture;

use core\files\curl_security_helper_base;
use Middag\Framework\Http\Client\DefaultDestinationGuard;

/**
 * A unit-test stand-in for Moodle's `curl_security_helper`: it blocks an IP
 * literal URL outside the public ranges (as Moodle's default blocked hosts
 * do), every URL whose host is listed in `$blockedHosts`, and records each URL
 * it was asked about. `get_resolve_info()` answers `$resolveInfo` when given.
 *
 * The documentation ranges (RFC 5737, RFC 3849) stand for public addresses
 * here: the tests write their public destinations in them, so no test names
 * a real machine. Moodle's default blocked hosts do not list them either.
 *
 * @internal
 */
class FakeCurlSecurityHelper extends curl_security_helper_base
{
    /** The ranges the tests use as public addresses. */
    private const DOCUMENTATION_RANGES = ['192.0.2.0/24', '198.51.100.0/24', '203.0.113.0/24', '2001:db8::/32'];

    /** @var list<string> */
    public array $asked = [];

    /**
     * @param list<string> $blockedHosts
     */
    public function __construct(public array $blockedHosts = []) {}

    public function url_is_blocked($url): bool
    {
        $this->asked[] = (string) $url;
        $host = strtolower(trim((string) parse_url((string) $url, PHP_URL_HOST), '[]'));

        if (in_array($host, $this->blockedHosts, true)) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && !DefaultDestinationGuard::isPublic($host)
            && !self::isDocumentation($host);
    }

    public function get_blocked_url_string(): string
    {
        return 'blocked';
    }

    private static function isDocumentation(string $ip): bool
    {
        $address = (string) inet_pton($ip);

        foreach (self::DOCUMENTATION_RANGES as $range) {
            [$network, $bits] = explode('/', $range);
            $base = (string) inet_pton($network);

            if (strlen($base) !== strlen($address)) {
                continue;
            }

            $bytes = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;

            if (strncmp($address, $base, $bytes) !== 0) {
                continue;
            }

            if ($rest === 0) {
                return true;
            }

            $mask = (0xFF << (8 - $rest)) & 0xFF;

            if ((ord($address[$bytes]) & $mask) === (ord($base[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
