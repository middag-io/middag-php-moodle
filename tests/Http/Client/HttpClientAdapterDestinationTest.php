<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Client;

use core\files\curl_security_helper_base;
use Middag\Framework\Shared\Enum\DebugMode;
use Middag\Moodle\Http\Client\HttpClientAdapter;
use Middag\Moodle\Shared\Util\Debug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use stdClass;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Proxy and destination policy of HttpClientAdapter: Moodle's proxytype and
 * proxybypass, the http/https allow-list, Moodle's blocked hosts/ports check on
 * every redirect hop, and the manual redirect following that makes that check
 * possible. The adapter is built through its real constructor with a
 * MockHttpClient transport, a fake security helper and a fake bypass callable.
 *
 * @internal
 */
#[CoversClass(HttpClientAdapter::class)]
final class HttpClientAdapterDestinationTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<int, string>, body: string, options: array<string, mixed>}> */
    private array $captured = [];

    /** @var list<MockResponse> */
    private array $queue = [];

    private mixed $prevCfg = null;

    protected function setUp(): void
    {
        $this->captured = [];
        $this->queue = [];
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = new stdClass();
        unset($GLOBALS['__middag_test_mtrace']);
        Debug::setRuntime(new NullLogger(), static fn (): int => DebugMode::Full->value);
    }

    protected function tearDown(): void
    {
        Debug::resetRuntime();

        if ($this->prevCfg === null) {
            unset($GLOBALS['CFG']);
        } else {
            $GLOBALS['CFG'] = $this->prevCfg;
        }

        unset($GLOBALS['__middag_test_mtrace']);
    }

    // ---- Proxy -------------------------------------------------------------

    #[Test]
    public function testHttpProxyCarriesPortAndUrlEncodedCredentials(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxyport = 8080;
        $GLOBALS['CFG']->proxytype = 'HTTP';
        $GLOBALS['CFG']->proxyuser = 'bob';
        $GLOBALS['CFG']->proxypassword = 's@cr:t';

        $this->adapter()->get('https://api.test/ping');

        self::assertSame('http://bob:s%40cr%3At@proxy.internal.test:8080', $this->lastRequest()['options']['proxy']);
    }

    #[Test]
    public function testSocks5ProxyTypeSelectsTheSocks5Scheme(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxyport = 1080;
        $GLOBALS['CFG']->proxytype = 'SOCKS5';

        $this->adapter()->get('https://api.test/ping');

        self::assertSame('socks5://proxy.internal.test:1080', $this->lastRequest()['options']['proxy']);
    }

    #[Test]
    public function testMissingProxyTypeDefaultsToHttp(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';

        $this->adapter()->get('https://api.test/ping');

        self::assertSame('http://proxy.internal.test', $this->lastRequest()['options']['proxy']);
    }

    #[Test]
    public function testProxyBypassSkipsTheProxyOnlyForMatchedUrls(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $asked = [];
        $bypass = static function (string $url) use (&$asked): bool {
            $asked[] = $url;

            return str_contains($url, 'intranet.test');
        };

        $adapter = $this->adapter(proxyBypass: $bypass);

        $adapter->get('https://intranet.test/a');
        self::assertSame('*', $this->lastRequest()['options']['no_proxy']);

        $adapter->get('https://api.test/b');
        self::assertFalse($this->bypassedProxy());
        self::assertSame('http://proxy.internal.test', $this->lastRequest()['options']['proxy']);

        self::assertSame(['https://intranet.test/a', 'https://api.test/b'], $asked);
    }

    #[Test]
    public function testProxyBypassIsNotConsultedWithoutAProxy(): void
    {
        $called = false;

        $this->adapter(proxyBypass: static function () use (&$called): bool {
            $called = true;

            return true;
        })->get('https://api.test/ping');

        self::assertFalse($called);
        self::assertFalse($this->bypassedProxy());
    }

    // ---- Destination check -------------------------------------------------

    #[Test]
    public function testBlockedDestinationIsNotSentAndReturnsNull(): void
    {
        $helper = $this->helper(['169.254.169.254']);

        $result = $this->adapter($helper)->get('http://169.254.169.254/latest/meta-data');

        self::assertNull($result);
        self::assertSame([], $this->captured);
        self::assertSame(['http://169.254.169.254/latest/meta-data'], $helper->checked);
        self::assertTrue($this->mtraceContains('HTTP Destination refused GET http://169.254.169.254/latest/meta-data'));
    }

    #[Test]
    public function testBlockedPortIsRefused(): void
    {
        $helper = $this->helper([], [6379]);

        self::assertNull($this->adapter($helper)->get('http://cache.test:6379/'));
        self::assertSame([], $this->captured);
    }

    #[Test]
    public function testAllowedDestinationIsSent(): void
    {
        $helper = $this->helper(['blocked.test']);

        $response = $this->adapter($helper)->get('https://api.test/ok');

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(['https://api.test/ok'], $helper->checked);
    }

    /**
     * @param non-empty-string $url
     */
    #[Test]
    #[DataProvider('refusedSchemes')]
    public function testOnlyHttpAndHttpsUrlsAreSent(string $url): void
    {
        self::assertNull($this->adapter()->get($url));
        self::assertSame([], $this->captured);
        self::assertTrue($this->mtraceContains('only http and https'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSchemes(): iterable
    {
        yield 'file' => ['file:///etc/passwd'];

        yield 'ftp' => ['ftp://files.test/a'];

        yield 'gopher' => ['gopher://cache.test:6379/_INFO'];

        yield 'dict' => ['dict://cache.test:11211/stat'];

        yield 'no host' => ['http:///path'];
    }

    // ---- Base URI and absolute URIs ----------------------------------------

    /**
     * @param non-empty-string $uri
     */
    #[Test]
    #[DataProvider('baseUriCases')]
    public function testOnlyHttpOrHttpsUrlsWithAHostSkipTheBaseUri(string $uri, string $expected): void
    {
        $response = $this->adapter(baseUri: 'https://base.test/api/')->get($uri);

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame($expected, $this->lastRequest()['url']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function baseUriCases(): iterable
    {
        yield 'relative path starting with http' => ['httpbin/x', 'https://base.test/api/httpbin/x'];

        yield 'relative path starting with https' => ['httpsfoo', 'https://base.test/api/httpsfoo'];

        yield 'leading slash' => ['/users', 'https://base.test/api/users'];

        yield 'host:port-looking path' => ['httpbin:8080/x', 'https://base.test/api/httpbin:8080/x'];

        yield 'absolute https' => ['https://x.test/a', 'https://x.test/a'];

        yield 'upper-case scheme' => ['HTTP://x.test/a', 'http://x.test/a'];
    }

    /**
     * @param non-empty-string $uri
     */
    #[Test]
    #[DataProvider('foreignSchemeUris')]
    public function testOtherSchemesAreNotJoinedToTheBaseUriButRefused(string $uri): void
    {
        self::assertNull($this->adapter(baseUri: 'https://base.test/api')->get($uri));
        self::assertSame([], $this->captured);
        self::assertTrue($this->mtraceContains('HTTP Destination refused GET ' . $uri));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignSchemeUris(): iterable
    {
        yield 'ftp' => ['ftp://files.test/a'];

        yield 'file' => ['file:///etc/passwd'];

        yield 'http without host' => ['http:///path'];
    }

    #[Test]
    public function testDirectRequestIsPinnedToTheAddressTheHelperVetted(): void
    {
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5,203.0.113.6']);

        $this->adapter($helper)->get('https://api.test/ok');

        self::assertSame(['api.test' => '203.0.113.5'], $this->lastRequest()['options']['resolve']);
    }

    #[Test]
    public function testProxiedRequestIsNotPinned(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $this->adapter($helper)->get('https://api.test/ok');

        self::assertEmpty($this->lastRequest()['options']['resolve'] ?? []);
    }

    // ---- Redirects ---------------------------------------------------------

    #[Test]
    public function testTransportNeverFollowsRedirectsOnItsOwn(): void
    {
        $this->adapter()->get('https://api.test/ok');

        self::assertSame(0, $this->lastRequest()['options']['max_redirects']);
    }

    #[Test]
    public function testRedirectToABlockedHostIsRefused(): void
    {
        $helper = $this->helper(['127.0.0.1']);
        $this->queue = [
            $this->redirect(302, 'http://127.0.0.1:8080/admin'),
        ];

        $result = $this->adapter($helper)->get('https://api.test/start');

        self::assertNull($result);
        self::assertCount(1, $this->captured);
        self::assertSame(['https://api.test/start', 'http://127.0.0.1:8080/admin'], $helper->checked);
        self::assertTrue($this->mtraceContains('HTTP Destination refused GET http://127.0.0.1:8080/admin'));
    }

    #[Test]
    public function testRedirectToANonHttpSchemeIsRefused(): void
    {
        $this->queue = [$this->redirect(301, 'file:///etc/passwd')];

        self::assertNull($this->adapter()->get('https://api.test/start'));
        self::assertCount(1, $this->captured);
    }

    #[Test]
    public function testEveryAllowedHopIsCheckedAndFollowed(): void
    {
        $helper = $this->helper(['blocked.test']);
        $this->queue = [
            $this->redirect(301, '/v2/items'),
            $this->redirect(302, 'https://cdn.test/items?x=1'),
            new MockResponse('DONE', ['http_code' => 200]),
        ];

        $response = $this->adapter($helper)->get('https://api.test/v1/items');

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame('DONE', (string) $response->getBody());
        self::assertSame(
            ['https://api.test/v1/items', 'https://api.test/v2/items', 'https://cdn.test/items?x=1'],
            array_column($this->captured, 'url'),
        );
        self::assertSame($helper->checked, array_column($this->captured, 'url'));
    }

    #[Test]
    public function testSeeOtherAndPostRedirectsBecomeBodylessGet(): void
    {
        $this->queue = [
            $this->redirect(302, '/done'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $this->adapter()->post('https://api.test/submit', ['a' => 1]);

        self::assertSame('POST', $this->captured[0]['method']);
        self::assertSame('GET', $this->captured[1]['method']);
        self::assertSame('', $this->captured[1]['body']);
        self::assertFalse($this->headerSent(1, 'Content-Type:'));
    }

    #[Test]
    public function testTemporaryRedirectKeepsMethodAndBody(): void
    {
        $this->queue = [
            $this->redirect(307, '/retry'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $this->adapter()->put('https://api.test/items/1', ['qty' => 2]);

        self::assertSame('PUT', $this->captured[1]['method']);
        self::assertSame('{"qty":2}', $this->captured[1]['body']);
        self::assertTrue($this->headerSent(1, 'Content-Type: application/json'));
    }

    #[Test]
    public function testCrossOriginRedirectDropsAuthorization(): void
    {
        $this->queue = [
            $this->redirect(302, '/same'),
            $this->redirect(302, 'https://other.test/x'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $adapter = $this->adapter();
        $adapter->setAuthorizationBearer('TOK');
        $adapter->get('https://api.test/start');

        self::assertTrue($this->headerSent(0, 'Authorization: Bearer TOK'));
        self::assertTrue($this->headerSent(1, 'Authorization: Bearer TOK'));
        self::assertFalse($this->headerSent(2, 'Authorization:'));
    }

    #[Test]
    public function testRedirectLoopStopsAfterTheLimitAndReturnsTheLast3xx(): void
    {
        for ($i = 0; $i <= HttpClientAdapter::MAX_REDIRECTS; ++$i) {
            $this->queue[] = $this->redirect(302, '/loop' . $i);
        }

        $response = $this->adapter()->get('https://api.test/loop');

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(302, $response->getStatusCode());
        self::assertCount(HttpClientAdapter::MAX_REDIRECTS + 1, $this->captured);
    }

    #[Test]
    public function testRedirectWithoutLocationIsReturnedAsIs(): void
    {
        $this->queue = [new MockResponse('', ['http_code' => 304])];

        $response = $this->adapter()->get('https://api.test/cached');

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(304, $response->getStatusCode());
    }

    #[Test]
    #[DataProvider('locations')]
    public function testLocationIsResolvedAgainstTheCurrentUrl(string $location, string $base, ?string $expected): void
    {
        $resolve = new ReflectionMethod(HttpClientAdapter::class, 'resolveLocation');

        self::assertSame($expected, $resolve->invoke(null, $location, $base));
    }

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function locations(): iterable
    {
        yield 'absolute' => ['https://b.test/x', 'https://a.test/p/q', 'https://b.test/x'];

        yield 'scheme relative' => ['//b.test/x', 'https://a.test/p/q', 'https://b.test/x'];

        yield 'absolute path' => ['/x?y=1', 'https://a.test:8443/p/q', 'https://a.test:8443/x?y=1'];

        yield 'relative path' => ['r', 'https://a.test/p/q', 'https://a.test/p/r'];

        yield 'dot segments' => ['../../r/./s', 'https://a.test/p/q/t', 'https://a.test/r/s'];

        yield 'above root' => ['../../../x', 'https://a.test/p', 'https://a.test/x'];

        yield 'query only' => ['?z=2', 'https://a.test/p/q?y=1', 'https://a.test/p/q?z=2'];

        yield 'fragment dropped' => ['/x#frag', 'https://a.test/', 'https://a.test/x'];

        yield 'ipv6 base' => ['/x', 'http://[::1]:8080/p', 'http://[::1]:8080/x'];

        yield 'line break refused' => ["/x\r\nHost: evil", 'https://a.test/', null];
    }

    // ---- helpers -----------------------------------------------------------

    private function adapter(?curl_security_helper_base $helper = null, ?callable $proxyBypass = null, string $baseUri = ''): HttpClientAdapter
    {
        $transport = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? '';
            $this->captured[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options['headers'] ?? [],
                'body' => is_string($body) ? $body : '',
                'options' => $options,
            ];

            return array_shift($this->queue) ?? new MockResponse('ok', ['http_code' => 200]);
        });

        return new HttpClientAdapter($baseUri, $helper, $proxyBypass, $transport);
    }

    private function redirect(int $status, string $location): MockResponse
    {
        return new MockResponse('', ['http_code' => $status, 'response_headers' => ['Location: ' . $location]]);
    }

    /**
     * @param list<string> $blockedHosts
     * @param list<int>    $blockedPorts
     * @param list<string> $resolveInfo
     */
    private function helper(array $blockedHosts = [], array $blockedPorts = [], array $resolveInfo = []): FakeCurlSecurityHelper
    {
        return new FakeCurlSecurityHelper($blockedHosts, $blockedPorts, $resolveInfo);
    }

    /**
     * @return array{method: string, url: string, headers: array<int, string>, body: string, options: array<string, mixed>}
     */
    private function lastRequest(): array
    {
        self::assertNotEmpty($this->captured, 'No request was captured.');

        return $this->captured[array_key_last($this->captured)];
    }

    private function bypassedProxy(): bool
    {
        $options = $this->lastRequest()['options'];

        return array_key_exists('no_proxy', $options) && $options['no_proxy'] === '*';
    }

    private function headerSent(int $index, string $prefix): bool
    {
        foreach ($this->captured[$index]['headers'] as $header) {
            if (str_starts_with($header, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function mtraceContains(string $needle): bool
    {
        foreach ($GLOBALS['__middag_test_mtrace'] ?? [] as $line) {
            if (str_contains((string) $line, $needle)) {
                return true;
            }
        }

        return false;
    }
}

/**
 * Test double for Moodle's curl_security_helper: blocks listed hosts and ports,
 * records every URL it was asked about, and reports fixed resolve info.
 *
 * @internal
 */
final class FakeCurlSecurityHelper extends curl_security_helper_base
{
    /** @var list<string> */
    public array $checked = [];

    /**
     * @param list<string> $blockedHosts
     * @param list<int>    $blockedPorts
     * @param list<string> $resolveInfo
     */
    public function __construct(
        private readonly array $blockedHosts,
        private readonly array $blockedPorts,
        private readonly array $resolveInfo,
    ) {}

    public function url_is_blocked($url): bool
    {
        $this->checked[] = $url;
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        return in_array($host, $this->blockedHosts, true) || in_array($port, $this->blockedPorts, true);
    }

    public function get_blocked_url_string(): string
    {
        return 'This URL is blocked.';
    }

    /**
     * @return list<string>
     */
    public function get_resolve_info(): array
    {
        return $this->resolveInfo;
    }
}
