<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use Closure;
use core\files\curl_security_helper;
use Middag\Framework\Http\Client\Conformance\HttpClientDecoratorConformanceTestCase;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The framework's outbound HTTP client kit with Moodle's real
 * curl_security_helper. The kit's private, loopback, link-local and IPv6
 * local ranges are the site's blocked hosts for the test (set on `$CFG`, the
 * setting the helper reads, and restored after): the decision is Moodle's
 * own code over the site setting, and the kit's inner client never connects.
 * The kit's host names resolve through the runner's /etc/hosts (see the CI
 * step "Resolve the HTTP client kit's host names"), because the helper looks
 * a name up itself.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleHttpClientGuardPortTest extends HttpClientDecoratorConformanceTestCase
{
    private const string BLOCKED_HOSTS = "127.0.0.0/8\n0.0.0.0\n10.0.0.0/8\n172.16.0.0/12\n192.168.0.0/16\n169.254.0.0/16\nlocalhost\n::1\nfe80::/10\nfc00::/7";

    private mixed $previousBlocked = null;

    private mixed $previousPorts = null;

    protected function setUp(): void
    {
        global $CFG;

        parent::setUp();
        $this->previousBlocked = $CFG->curlsecurityblockedhosts ?? null;
        $this->previousPorts = $CFG->curlsecurityallowedport ?? null;
        $CFG->curlsecurityblockedhosts = self::BLOCKED_HOSTS;
        $CFG->curlsecurityallowedport = "443\n80";
    }

    protected function tearDown(): void
    {
        global $CFG;

        $CFG->curlsecurityblockedhosts = $this->previousBlocked;
        $CFG->curlsecurityallowedport = $this->previousPorts;
        parent::tearDown();
    }

    protected function createDecoratedClient(HttpClientInterface $inner, Closure $resolve): HttpClientInterface
    {
        $guard = new MoodleDestinationGuard(new curl_security_helper(), static fn (): array => [], static fn (string $host): array => [$resolve($host)]);

        return (new GuardedHttpClient($inner, $guard))->withOptions($guard->clientOptions());
    }

    protected function createProxiedClient(HttpClientInterface $inner, Closure $resolve, string $proxyIp): HttpClientInterface
    {
        $cfg = new stdClass();
        $cfg->proxyhost = $proxyIp;
        $cfg->proxyport = 3128;
        $cfg->proxytype = 'HTTP';
        $cfg->proxybypass = '';

        $guard = new MoodleDestinationGuard(new curl_security_helper(), static fn (): array => [], static fn (string $host): array => [$resolve($host)], $cfg);

        return (new GuardedHttpClient($inner, $guard))->withOptions($guard->clientOptions());
    }
}
