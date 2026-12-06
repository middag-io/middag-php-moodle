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
 * @internal
 */
class FakeCurlSecurityHelper extends curl_security_helper_base
{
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

        return filter_var($host, FILTER_VALIDATE_IP) !== false && !DefaultDestinationGuard::isPublic($host);
    }

    public function get_blocked_url_string(): string
    {
        return 'blocked';
    }
}
