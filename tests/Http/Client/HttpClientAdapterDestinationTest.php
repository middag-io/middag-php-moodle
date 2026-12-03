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
use RuntimeException;
use stdClass;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Proxy and destination policy of HttpClientAdapter: Moodle's proxytype and
 * proxybypass, the http/https allow-list, Moodle's blocked hosts/ports check on
 * every redirect hop, and the manual redirect following that makes that check
 * possible; the proxy environment, where only a proxy that resolves names
 * itself drops the address pin and the IPv4 hold; and the plugins' security
 * helpers. The adapter is built through its real constructor with a
 * MockHttpClient transport, a fake security helper, a fake bypass callable and
 * fake plugin helpers.
 *
 * @internal
 */
#[CoversClass(HttpClientAdapter::class)]
final class HttpClientAdapterDestinationTest extends TestCase
{
    private const array PROXY_ENV = ['no_proxy', 'NO_PROXY', 'http_proxy', 'https_proxy', 'HTTPS_PROXY', 'all_proxy', 'ALL_PROXY'];

    /** @var list<array{method: string, url: string, headers: array<int, string>, body: string, options: array<string, mixed>}> */
    private array $captured = [];

    /** @var list<MockResponse> */
    private array $queue = [];

    private mixed $prevCfg = null;

    /** @var array<string, mixed> */
    private array $prevServer = [];

    private mixed $prevEnvHttpProxy = null;

    private false|string $prevGetenvHttpProxy = false;

    private mixed $prevPluginFunctions = null;

    protected function setUp(): void
    {
        $this->captured = [];
        $this->queue = [];
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = new stdClass();
        unset($GLOBALS['__middag_test_mtrace']);
        $this->prevServer = [];
        foreach (self::PROXY_ENV as $name) {
            if (array_key_exists($name, $_SERVER)) {
                $this->prevServer[$name] = $_SERVER[$name];
            }
            unset($_SERVER[$name]);
        }
        // Symfony reads HTTP_PROXY from $_ENV, then getenv(), on the CLI.
        $this->prevEnvHttpProxy = $_ENV['HTTP_PROXY'] ?? null;
        unset($_ENV['HTTP_PROXY']);
        $this->prevGetenvHttpProxy = getenv('HTTP_PROXY', true);
        putenv('HTTP_PROXY');
        $this->prevPluginFunctions = $GLOBALS['__middag_test_plugin_functions'] ?? null;
        unset($GLOBALS['__middag_test_plugin_functions']['curl_security_helper']);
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

        foreach (self::PROXY_ENV as $name) {
            unset($_SERVER[$name]);
        }
        foreach ($this->prevServer as $name => $value) {
            $_SERVER[$name] = $value;
        }

        unset($_ENV['HTTP_PROXY']);
        if ($this->prevEnvHttpProxy !== null) {
            $_ENV['HTTP_PROXY'] = $this->prevEnvHttpProxy;
        }
        putenv($this->prevGetenvHttpProxy === false ? 'HTTP_PROXY' : 'HTTP_PROXY=' . $this->prevGetenvHttpProxy);

        if ($this->prevPluginFunctions === null) {
            unset($GLOBALS['__middag_test_plugin_functions']);
        } else {
            $GLOBALS['__middag_test_plugin_functions'] = $this->prevPluginFunctions;
        }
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
    public function testEnvironmentNoProxyCannotSkipTheMoodleProxy(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $_SERVER['no_proxy'] = 'api.test';
        $_SERVER['NO_PROXY'] = '*';

        $this->adapter(proxyBypass: static fn (): bool => false)->get('https://api.test/ping');

        $options = $this->lastRequest()['options'];
        self::assertSame('http://proxy.internal.test', $options['proxy']);
        self::assertSame('', $options['no_proxy']);
    }

    #[Test]
    public function testWithoutAMoodleProxyTheEnvironmentProxySettingsAreLeftToTheTransport(): void
    {
        $_SERVER['https_proxy'] = 'http://env-proxy.test:3128';
        $_SERVER['no_proxy'] = 'intranet.test';
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $this->adapter($helper)->get('https://api.test/ping');

        $options = $this->lastRequest()['options'];
        self::assertNull($options['proxy'] ?? null);
        self::assertNull($options['no_proxy'] ?? null);
        self::assertSame(['https://api.test/ping'], $helper->checked);
    }

    /**
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('environmentProxies')]
    public function testAnEnvironmentProxyDropsThePinAndTheIpv4Hold(string $url, array $server): void
    {
        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5', 'api.test:80:203.0.113.5']);

        $this->adapter($helper)->get($url);

        $options = $this->lastRequest()['options'];
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([], $options['extra']['curl'] ?? []);
        self::assertSame([$url], $helper->checked);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function environmentProxies(): iterable
    {
        yield 'http_proxy for http' => ['http://api.test/ok', ['http_proxy' => 'http://env-proxy.test:3128']];

        yield 'http_proxy also for https' => ['https://api.test/ok', ['http_proxy' => 'http://env-proxy.test:3128']];

        yield 'https_proxy' => ['https://api.test/ok', ['https_proxy' => 'http://env-proxy.test:3128']];

        yield 'HTTPS_PROXY' => ['https://api.test/ok', ['HTTPS_PROXY' => 'http://env-proxy.test:3128']];

        yield 'all_proxy' => ['https://api.test/ok', ['all_proxy' => 'socks5h://env-proxy.test:1080']];

        yield 'ALL_PROXY' => ['http://api.test/ok', ['ALL_PROXY' => 'socks4a://env-proxy.test:1080']];

        yield 'https scheme proxy' => ['https://api.test/ok', ['https_proxy' => 'https://env-proxy.test:3128']];

        yield 'proxy without a scheme' => ['https://api.test/ok', ['https_proxy' => 'env-proxy.test:3128']];

        yield 'upper-case scheme' => ['https://api.test/ok', ['https_proxy' => 'SOCKS5H://env-proxy.test:1080']];

        yield 'no_proxy names another host' => ['https://api.test/ok', ['https_proxy' => 'http://env-proxy.test:3128', 'no_proxy' => 'intranet.test, other.test']];
    }

    #[Test]
    public function testCliHttpProxyFromTheEnvironmentDropsThePin(): void
    {
        $_ENV['HTTP_PROXY'] = 'http://env-proxy.test:3128';
        $helper = $this->helper([], [], ['api.test:80:203.0.113.5']);

        $this->adapter($helper)->get('http://api.test/ok');

        self::assertEmpty($this->lastRequest()['options']['resolve'] ?? []);
    }

    #[Test]
    public function testHttpsProxyOnlyIsNotUsedForHttpUrls(): void
    {
        $_SERVER['https_proxy'] = 'http://env-proxy.test:3128';
        $helper = $this->helper([], [], ['api.test:80:203.0.113.5']);

        $this->adapter($helper)->get('http://api.test/ok');

        self::assertSame(['api.test' => '203.0.113.5'], $this->lastRequest()['options']['resolve']);
    }

    /**
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('environmentNoProxyMatches')]
    public function testAHostMatchedByNoProxyIsStillPinned(array $server): void
    {
        $_SERVER['https_proxy'] = 'http://env-proxy.test:3128';
        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $this->adapter($helper)->get('https://api.test/ok');

        self::assertSame(['api.test' => '203.0.113.5'], $this->lastRequest()['options']['resolve']);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function environmentNoProxyMatches(): iterable
    {
        yield 'wildcard' => [['no_proxy' => '*']];

        yield 'exact host' => [['no_proxy' => 'intranet.test,api.test']];

        yield 'parent domain' => [['no_proxy' => 'test']];

        yield 'parent domain with a leading dot' => [['NO_PROXY' => '.test']];

        yield 'case-insensitive' => [['no_proxy' => 'API.TEST']];

        yield 'rule with a trailing dot' => [['no_proxy' => 'api.test.']];
    }

    /**
     * libcurl removes a trailing dot from the host before it checks no_proxy,
     * so such a host goes direct and must keep the pin and the IPv4 hold.
     *
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('trailingDotNoProxyMatches')]
    public function testAHostWithATrailingDotMatchedByNoProxyIsStillPinnedAndHeldToIpv4(string $url, array $server): void
    {
        $_SERVER['http_proxy'] = 'http://env-proxy.test:3128';
        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);

        $this->adapter($this->helper([], [], [$host . ':80:203.0.113.5']))->get($url);
        self::assertSame([$host => '203.0.113.5'], $this->lastRequest()['options']['resolve']);

        $this->adapter(new LegacyFakeCurlSecurityHelper())->get($url);
        $options = $this->lastRequest()['options'];
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4], $options['extra']['curl'] ?? null);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function trailingDotNoProxyMatches(): iterable
    {
        yield 'parent domain' => ['http://x.corp.example./ok', ['no_proxy' => 'corp.example']];

        yield 'exact host' => ['http://localhost./ok', ['no_proxy' => 'localhost']];

        yield 'both with a trailing dot' => ['http://x.corp.example./ok', ['NO_PROXY' => '.corp.example.']];
    }

    /**
     * A SOCKS proxy from the environment without remote name resolution makes
     * libcurl resolve the target locally, so the hop keeps the pin and the
     * IPv4 hold, as through Moodle's own SOCKS5 proxy.
     *
     * @param array<string, string> $server
     */
    #[Test]
    #[DataProvider('locallyResolvingEnvironmentProxies')]
    public function testAnEnvironmentProxyThatResolvesLocallyKeepsThePinAndTheIpv4Hold(string $url, array $server): void
    {
        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80;

        $this->adapter($this->helper([], [], [sprintf('%s:%d:203.0.113.5', $host, $port)]))->get($url);
        self::assertSame([$host => '203.0.113.5'], $this->lastRequest()['options']['resolve']);

        $this->adapter(new LegacyFakeCurlSecurityHelper())->get($url);
        $options = $this->lastRequest()['options'];
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4], $options['extra']['curl'] ?? null);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function locallyResolvingEnvironmentProxies(): iterable
    {
        yield 'all_proxy socks5' => ['https://api.test/ok', ['all_proxy' => 'socks5://env-proxy.test:1080']];

        yield 'ALL_PROXY socks5' => ['http://api.test/ok', ['ALL_PROXY' => 'socks5://env-proxy.test:1080']];

        yield 'https_proxy socks4' => ['https://api.test/ok', ['https_proxy' => 'socks4://env-proxy.test:1080']];

        yield 'http_proxy SOCKS5' => ['http://api.test/ok', ['http_proxy' => 'SOCKS5://env-proxy.test:1080']];

        yield 'unknown scheme' => ['http://api.test/ok', ['http_proxy' => 'socks://env-proxy.test:1080']];
    }

    #[Test]
    public function testTheEnvironmentProxyIsIgnoredWhenAMoodleProxyIsSet(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxytype = 'SOCKS5';
        $_SERVER['https_proxy'] = 'http://env-proxy.test:3128';
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $this->adapter($helper)->get('https://api.test/ok');

        $options = $this->lastRequest()['options'];
        self::assertSame('socks5://proxy.internal.test', $options['proxy']);
        self::assertSame(['api.test' => '203.0.113.5'], $options['resolve']);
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
        // Moodle's get_resolve_info() shape: one "host:port:ip" entry per vetted address.
        $helper = $this->helper([], [], ['other.test:443:198.51.100.1', 'api.test:443:203.0.113.5', 'api.test:443:203.0.113.6']);

        $this->adapter($helper)->get('https://api.test/ok');

        self::assertSame(['api.test' => '203.0.113.5'], $this->lastRequest()['options']['resolve']);
        self::assertSame([], $this->lastRequest()['options']['extra']['curl'] ?? []);
    }

    #[Test]
    public function testDefensiveAddressListEntryIsPinnedToItsFirstAddress(): void
    {
        // Not a shape Moodle returns; read defensively as CURLOPT_RESOLVE allows it.
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5,203.0.113.6']);

        $this->adapter($helper)->get('https://api.test/ok');

        self::assertSame(['api.test' => '203.0.113.5'], $this->lastRequest()['options']['resolve']);
    }

    #[Test]
    public function testSocks5ProxiedRequestIsPinned(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxyport = 1080;
        $GLOBALS['CFG']->proxytype = 'SOCKS5';
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $this->adapter($helper)->get('https://api.test/ok');

        $options = $this->lastRequest()['options'];
        self::assertSame('socks5://proxy.internal.test:1080', $options['proxy']);
        self::assertSame(['api.test' => '203.0.113.5'], $options['resolve']);
    }

    #[Test]
    public function testHttpProxiedRequestIsPinnedAndStillGoesThroughTheProxy(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxyport = 3128;
        $helper = $this->helper([], [], ['api.test:443:203.0.113.5']);

        $response = $this->adapter($helper)->get('https://api.test/ok');

        self::assertInstanceOf(ResponseInterface::class, $response);
        $options = $this->lastRequest()['options'];
        self::assertSame('http://proxy.internal.test:3128', $options['proxy']);
        self::assertSame(['api.test' => '203.0.113.5'], $options['resolve']);
    }

    // ---- Plugin security helpers ------------------------------------------

    #[Test]
    public function testAPluginHelperThatBlocksTheUrlRefusesIt(): void
    {
        $core = $this->helper();
        $plugin = $this->helper(['internal.test']);

        $result = $this->adapter($core, pluginHelpers: static fn (): array => [$plugin])->get('https://internal.test/x');

        self::assertNull($result);
        self::assertSame([], $this->captured);
        self::assertSame(['https://internal.test/x'], $core->checked);
        self::assertSame(['https://internal.test/x'], $plugin->checked);
        self::assertTrue($this->mtraceContains("HTTP Destination refused GET https://internal.test/x: blocked by a plugin's cURL security helper"));
    }

    #[Test]
    public function testEveryPluginHelperIsAskedAndAllowedUrlsAreSent(): void
    {
        $first = $this->helper(['a.test']);
        $second = $this->helper(['b.test']);

        $response = $this->adapter(pluginHelpers: static fn (): array => [$first, null, $second])->get('https://api.test/ok');

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(['https://api.test/ok'], $first->checked);
        self::assertSame(['https://api.test/ok'], $second->checked);
    }

    #[Test]
    public function testARedirectHopBlockedByAPluginHelperIsRefused(): void
    {
        $plugin = $this->helper(['internal.test']);
        $this->queue = [$this->redirect(302, 'https://internal.test/admin')];

        $result = $this->adapter(pluginHelpers: static fn (): array => [$plugin])->get('https://api.test/start');

        self::assertNull($result);
        self::assertCount(1, $this->captured);
        self::assertSame(['https://api.test/start', 'https://internal.test/admin'], $plugin->checked);
    }

    #[Test]
    public function testAFailingPluginHelperRefusesTheDestination(): void
    {
        $result = $this->adapter(pluginHelpers: static function (): array {
            throw new RuntimeException('plugin lookup failed');
        })->get('https://api.test/ok');

        self::assertNull($result);
        self::assertSame([], $this->captured);
    }

    #[Test]
    public function testByDefaultThePluginsCurlSecurityHelperCallbacksAreAsked(): void
    {
        $plugin = $this->helper(['internal.test']);
        $GLOBALS['__middag_test_plugin_functions']['curl_security_helper'] = [
            'local' => ['guard' => static fn (): FakeCurlSecurityHelper => $plugin],
        ];

        $adapter = $this->adapter();

        self::assertNull($adapter->get('https://internal.test/x'));
        self::assertSame([], $this->captured);
        self::assertInstanceOf(ResponseInterface::class, $adapter->get('https://api.test/ok'));
        self::assertSame(['https://internal.test/x', 'https://api.test/ok'], $plugin->checked);
    }

    // ---- IPv4-only check ---------------------------------------------------

    #[Test]
    public function testUnpinnedDirectRequestToADnsNameIsHeldToIpv4(): void
    {
        $this->adapter(new LegacyFakeCurlSecurityHelper())->get('https://api.test/ok');

        $options = $this->lastRequest()['options'];
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4], $options['extra']['curl'] ?? null);
    }

    #[Test]
    public function testUnpinnedRequestIsHeldToIpv4WhenTheHelperResolvedOtherNames(): void
    {
        $this->adapter($this->helper([], [], ['other.test:443:198.51.100.1']))->get('https://api.test/ok');

        $options = $this->lastRequest()['options'];
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4], $options['extra']['curl'] ?? null);
    }

    #[Test]
    public function testIpv4IsNotForcedWhenTheHelperResolvedNothing(): void
    {
        // get_resolve_info() returns [] when the helper resolved no name (no IP rules).
        $helper = $this->helper();

        $this->adapter($helper)->get('https://api.test/ok');

        $options = $this->lastRequest()['options'];
        self::assertSame(['https://api.test/ok'], $helper->checked);
        self::assertEmpty($options['resolve'] ?? []);
        self::assertSame([], $options['extra']['curl'] ?? []);
    }

    #[Test]
    public function testUnpinnedSocks5RequestIsHeldToIpv4(): void
    {
        $GLOBALS['CFG']->proxyhost = 'proxy.internal.test';
        $GLOBALS['CFG']->proxytype = 'SOCKS5';

        $this->adapter(new LegacyFakeCurlSecurityHelper())->get('https://api.test/ok');

        self::assertSame([CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4], $this->lastRequest()['options']['extra']['curl'] ?? null);
    }

    /**
     * @param array<string, mixed> $cfg
     */
    #[Test]
    #[DataProvider('notHeldToIpv4')]
    public function testIpv4IsNotForcedWhenTheCheckDoesNotApply(string $url, array $cfg, bool $enabled, bool $withHelper): void
    {
        foreach ($cfg as $key => $value) {
            $GLOBALS['CFG']->{$key} = $value;
        }
        $helper = $withHelper ? new LegacyFakeCurlSecurityHelper($enabled) : null;

        $this->adapter($helper)->get($url);

        self::assertSame([], $this->lastRequest()['options']['extra']['curl'] ?? []);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, bool, bool}>
     */
    public static function notHeldToIpv4(): iterable
    {
        yield 'no helper' => ['https://api.test/ok', [], true, false];

        yield 'helper disabled' => ['https://api.test/ok', [], false, true];

        yield 'ipv4 literal' => ['https://203.0.113.5/ok', [], true, true];

        yield 'ipv6 literal' => ['https://[2001:db8::1]/ok', [], true, true];

        yield 'http proxy resolves the name' => ['https://api.test/ok', ['proxyhost' => 'proxy.internal.test'], true, true];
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

        $result = $this->adapter($helper)->get('http://api.test/start');

        self::assertNull($result);
        self::assertCount(1, $this->captured);
        self::assertSame(['http://api.test/start', 'http://127.0.0.1:8080/admin'], $helper->checked);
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
    public function testCrossOriginRedirectKeepsOnlyUserAgentAndAccept(): void
    {
        $this->queue = [
            $this->redirect(302, '/same'),
            $this->redirect(302, 'https://other.test/x'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $adapter = $this->adapter();
        $adapter->setHeader('X-Api-Key', 'KEY');
        $adapter->setHeader('Proxy-Authorization', 'Basic abc');
        $adapter->setHeader('Cookie', 'sid=1');
        $adapter->get('https://api.test/start');

        self::assertTrue($this->headerSent(1, 'X-Api-Key: KEY'));
        self::assertFalse($this->headerSent(2, 'X-Api-Key:'));
        self::assertFalse($this->headerSent(2, 'Proxy-Authorization:'));
        self::assertFalse($this->headerSent(2, 'Cookie:'));
        self::assertTrue($this->headerSent(2, 'User-Agent: MoodleBot'));
        self::assertTrue($this->headerSent(2, 'Accept: application/json'));
    }

    #[Test]
    public function testCrossOriginTemporaryRedirectWithABodyIsRefused(): void
    {
        $this->queue = [$this->redirect(307, 'https://other.test/collect')];

        $result = $this->adapter()->post('https://api.test/submit', ['secret' => 's']);

        self::assertNull($result);
        self::assertCount(1, $this->captured);
        self::assertTrue($this->mtraceContains('HTTP Redirect refused POST https://api.test/submit: a request body would be re-sent'));
    }

    #[Test]
    public function testCrossOriginMovedPermanentlyAfterPutIsRefused(): void
    {
        $this->queue = [$this->redirect(301, 'https://other.test/items/1')];

        $result = $this->adapter()->put('https://api.test/items/1', ['qty' => 2]);

        self::assertNull($result);
        self::assertCount(1, $this->captured);
        self::assertTrue($this->mtraceContains('HTTP Redirect refused PUT https://api.test/items/1: a request body would be re-sent'));
    }

    /**
     * @param 'patch'|'put' $call
     */
    #[Test]
    #[DataProvider('bodyCarryingCrossOriginRedirects')]
    public function testEveryCrossOriginHopThatStillCarriesABodyIsRefused(int $status, string $call): void
    {
        $this->queue = [$this->redirect($status, 'https://other.test/x')];

        self::assertNull($this->adapter()->{$call}('https://api.test/items/1', ['qty' => 2]));
        self::assertCount(1, $this->captured);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function bodyCarryingCrossOriginRedirects(): iterable
    {
        yield '302 after PUT' => [302, 'put'];

        yield '301 after PATCH' => [301, 'patch'];

        yield '302 after PATCH' => [302, 'patch'];

        yield '307 after PUT' => [307, 'put'];

        yield '308 after PATCH' => [308, 'patch'];
    }

    #[Test]
    public function testSameOriginMovedPermanentlyAfterPutKeepsMethodAndBody(): void
    {
        $this->queue = [
            $this->redirect(301, '/items/2'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $this->adapter()->put('https://api.test/items/1', ['qty' => 2]);

        self::assertCount(2, $this->captured);
        self::assertSame('PUT', $this->captured[1]['method']);
        self::assertSame('{"qty":2}', $this->captured[1]['body']);
    }

    #[Test]
    public function testCrossOriginSeeOtherAfterPostIsFollowedWithoutTheBody(): void
    {
        $this->queue = [
            $this->redirect(303, 'https://other.test/result'),
            new MockResponse('', ['http_code' => 200]),
        ];

        $this->adapter()->post('https://api.test/submit', ['a' => 1]);

        self::assertCount(2, $this->captured);
        self::assertSame('GET', $this->captured[1]['method']);
        self::assertSame('', $this->captured[1]['body']);
    }

    #[Test]
    public function testHttpsToHttpRedirectIsRefused(): void
    {
        $this->queue = [$this->redirect(302, 'http://api.test/plain')];

        self::assertNull($this->adapter()->get('https://api.test/start'));
        self::assertCount(1, $this->captured);
        self::assertTrue($this->mtraceContains('https to http downgrade'));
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

        self::assertSame($expected, $resolve->invoke($this->adapter(), $location, $base));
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

    private function adapter(
        ?curl_security_helper_base $helper = null,
        ?callable $proxyBypass = null,
        string $baseUri = '',
        ?callable $pluginHelpers = null,
    ): HttpClientAdapter {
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

        return new HttpClientAdapter($baseUri, $helper, $proxyBypass, $transport, $pluginHelpers);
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
        private readonly bool $enabled = true,
    ) {}

    public function is_enabled(): bool
    {
        return $this->enabled;
    }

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

/**
 * Test double for a security helper from before get_resolve_info(): it blocks
 * nothing and reports no resolve info at all.
 *
 * @internal
 */
final class LegacyFakeCurlSecurityHelper extends curl_security_helper_base
{
    public function __construct(private readonly bool $enabled = true) {}

    public function is_enabled(): bool
    {
        return $this->enabled;
    }

    public function url_is_blocked($url): bool
    {
        return false;
    }

    public function get_blocked_url_string(): string
    {
        return 'This URL is blocked.';
    }
}
