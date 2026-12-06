<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Closure;
use Middag\Framework\Http\Client\Conformance\HttpClientDecoratorConformanceTestCase;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The Moodle client (`GuardedHttpClient` with the Moodle guard) passes the
 * framework's decorator conformance kit, with the proxy capability on.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleHttpClientDecoratorTest extends HttpClientDecoratorConformanceTestCase
{
    protected function createDecoratedClient(HttpClientInterface $inner, Closure $resolve): HttpClientInterface
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => [$resolve($host)]);

        return (new GuardedHttpClient($inner, $guard))->withOptions($guard->clientOptions());
    }

    protected function createProxiedClient(HttpClientInterface $inner, Closure $resolve, string $proxyIp): HttpClientInterface
    {
        $cfg = new stdClass();
        $cfg->proxyhost = $proxyIp;
        $cfg->proxyport = 3128;
        $cfg->proxytype = 'HTTP';
        $cfg->proxybypass = '';

        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => [$resolve($host)], $cfg);

        return (new GuardedHttpClient($inner, $guard))->withOptions($guard->clientOptions());
    }
}
