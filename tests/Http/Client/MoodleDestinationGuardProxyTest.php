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

use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Exception\MoodleTransportException;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * With `$CFG->proxyhost` set and the host outside `proxybypass`, the guard
 * checks the URL, pins nothing and accepts only the proxy's own address; a
 * guard and client that disagree about the proxy refuse the request; and
 * `assertConnected()` runs on every reported `primary_ip`.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
#[CoversClass(MoodleBootstrap::class)]
final class MoodleDestinationGuardProxyTest extends TestCase
{
    private const string PROXY_IP = '10.20.30.40';

    /** @var list<array{string, array<string, mixed>}> */
    private array $reached = [];

    #[Test]
    public function theClientOptionsCarryMoodlesProxyAndItsBypassList(): void
    {
        $cfg = $this->cfg();
        $cfg->proxyuser = 'us er';
        $cfg->proxypassword = 'p@ss';
        $cfg->proxybypass = 'localhost, *.intranet.example ,10.0.0.0/8 internal.example';

        self::assertSame(
            ['proxy' => 'http://us%20er:p%40ss@proxy.example:3128', 'no_proxy' => 'localhost,.intranet.example,internal.example', 'extra' => ['curl' => [CURLOPT_PROXYAUTH => CURLAUTH_BASIC | CURLAUTH_NTLM]]],
            $this->guard($cfg)->clientOptions(),
        );

        $socks = $this->cfg();
        $socks->proxytype = 'SOCKS5';
        self::assertSame(['proxy' => 'socks5h://proxy.example:3128', 'no_proxy' => ''], $this->guard($socks)->clientOptions());

        $lower = clone $socks;
        $lower->proxytype = 'socks5';
        self::assertSame(['proxy' => 'http://proxy.example:3128', 'no_proxy' => ''], $this->guard($lower)->clientOptions(), 'core compares the proxy type exactly');

        self::assertSame(['no_proxy' => '*'], $this->guard(null)->clientOptions());
        self::assertSame(['no_proxy' => '*'], $this->guard(new stdClass())->clientOptions());
    }

    #[Test]
    public function withoutCredentialsNoProxyAuthIsSet(): void
    {
        $cfg = $this->cfg();
        $cfg->proxyuser = 'user';

        self::assertArrayNotHasKey('extra', $this->guard($cfg)->clientOptions(), 'a user without a password sends no credentials');
    }

    #[Test]
    public function theCurlTransportAcceptsTheProxyAuthOption(): void
    {
        $cfg = $this->cfg();
        $cfg->proxyuser = 'user';
        $cfg->proxypassword = 'secret';

        $guard = $this->guard($cfg);

        // CurlHttpClient validates extra.curl when the request is prepared; a refused option throws here.
        $response = (new CurlHttpClient())->request('GET', 'http://127.0.0.1:1/', $guard->clientOptions() + ['timeout' => 0.01]);
        self::assertSame(CURLAUTH_BASIC | CURLAUTH_NTLM, $guard->clientOptions()['extra']['curl'][CURLOPT_PROXYAUTH]);
        $response->cancel();
    }

    #[Test]
    public function aSocksProxyResolvesTheNameSoAnEmptyResolveIsSafe(): void
    {
        $cfg = $this->cfg();
        $cfg->proxytype = 'SOCKS5';

        $guard = $this->guard($cfg);

        // The proxy must resolve the destination (socks5h); with socks5 curl would resolve it locally, unpinned.
        self::assertStringStartsWith('socks5h://', $guard->clientOptions()['proxy'] ?? '');
        self::assertSame('ok', $this->proxiedClient($guard, [], self::PROXY_IP)->request('GET', 'https://far.example/')->getContent());
        self::assertSame([], $this->reached[0][1]['resolve'] ?? []);
        self::assertStringStartsWith('socks5h://', (string) $this->reached[0][1]['proxy']);
    }

    #[Test]
    public function anUnpinnedRequestOnlyEverGoesThroughAProxyThatResolvesNames(): void
    {
        foreach (['HTTP', 'SOCKS5', 'anything'] as $type) {
            $cfg = $this->cfg();
            $cfg->proxytype = $type;
            $guard = $this->guard($cfg);
            $this->reached = [];

            $this->proxiedClient($guard, [], self::PROXY_IP)->request('GET', 'https://far.example/')->getContent();

            self::assertSame([], $this->reached[0][1]['resolve'] ?? []);
            self::assertMatchesRegularExpression('#^(http|socks5h)://#', (string) $this->reached[0][1]['proxy'], $type);
        }
    }

    #[Test]
    public function aProxiedUrlIsCheckedButNotPinned(): void
    {
        $helper = new FakeCurlSecurityHelper();
        $resolved = [];
        $guard = new MoodleDestinationGuard($helper, static fn (): array => [], static function (string $host) use (&$resolved): array {
            $resolved[] = $host;

            return [self::PROXY_IP];
        }, $this->cfg());

        self::assertSame('', $guard->pin('far.example', 'https://far.example/x'));
        self::assertSame(['https://far.example/x'], $helper->asked);
        self::assertSame([], $resolved, 'the proxy resolves a proxied name, not the guard');
    }

    #[Test]
    public function aBlockedUrlIsStillRefusedBehindTheProxy(): void
    {
        $client = $this->proxiedClient($this->guard($this->cfg(), ['inner.example']), [], self::PROXY_IP);

        $this->expectException(TransportExceptionInterface::class);
        $client->request('GET', 'https://inner.example/')->getContent();
    }

    #[Test]
    public function throughTheProxyOnlyTheProxysAddressIsAccepted(): void
    {
        $guard = $this->guard($this->cfg());

        self::assertSame('ok', $this->proxiedClient($guard, [], self::PROXY_IP)->request('GET', 'https://far.example/')->getContent());
        self::assertSame([], $this->reached[0][1]['resolve'] ?? []);
        self::assertSame([self::PROXY_IP], $guard->resolveProxy('proxy.example'));

        $this->reached = [];
        $this->expectException(TransportExceptionInterface::class);
        $this->proxiedClient($guard, [], '93.184.216.34')->request('GET', 'https://far.example/')->getContent();
    }

    #[Test]
    public function assertConnectedRefusesAnyAddressForAProxiedUrl(): void
    {
        $guard = $this->guard($this->cfg());
        $guard->pin('far.example', 'https://far.example/');

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('93.184.216.34', 'https://far.example/');
    }

    #[Test]
    public function aProxiedLiteralDestinationIsNotAcceptedAsTheConnectedAddress(): void
    {
        $guard = $this->guard($this->cfg());

        self::assertSame('93.184.216.34', $guard->pin('93.184.216.34', 'https://93.184.216.34/'));

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('93.184.216.34', 'https://93.184.216.34/');
    }

    #[Test]
    public function onlyTheConfiguredProxyHostIsResolvedAsTheProxy(): void
    {
        $guard = $this->guard($this->cfg());

        try {
            $guard->resolveProxy('other-proxy.example');
            self::fail('another proxy host was accepted');
        } catch (MoodleTransportException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(MoodleTransportException::class);
        $this->guard(null)->resolveProxy('proxy.example');
    }

    /**
     * @param list<string> $answer
     */
    #[Test]
    #[DataProvider('proxiesNoProxyCanSitAt')]
    public function aProxyAtAnAddressNoProxyCanSitAtIsRefused(string $proxyHost, array $answer): void
    {
        $cfg = $this->cfg();
        $cfg->proxyhost = $proxyHost;

        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => $answer, $cfg);

        $this->expectException(MoodleTransportException::class);
        $this->expectExceptionMessage('link-local, metadata, multicast or unspecified');
        $guard->resolveProxy($proxyHost);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function proxiesNoProxyCanSitAt(): iterable
    {
        yield 'cloud metadata literal' => ['169.254.169.254', []];

        yield 'link-local literal' => ['169.254.10.1', []];

        yield 'IPv6 link-local literal' => ['fe80::1', []];

        yield 'AWS IPv6 metadata literal' => ['fd00:ec2::254', []];

        yield 'unspecified literal' => ['0.0.0.0', []];

        yield 'multicast literal' => ['224.0.0.1', []];

        yield 'IPv4-mapped metadata literal' => ['::ffff:169.254.169.254', []];

        yield 'NAT64 metadata literal' => ['64:ff9b::a9fe:a9fe', []];

        yield 'IPv6 unspecified literal' => ['::', []];

        yield 'Google Cloud IPv6 metadata literal' => ['fd20:ce::254', []];

        yield 'Azure wire server literal' => ['168.63.129.16', []];

        yield 'Alibaba Cloud metadata literal' => ['100.100.100.200', []];

        yield 'IPv4-compatible metadata literal' => ['::a9fe:a9fe', []];

        yield 'local-use NAT64 metadata literal' => ['64:ff9b:1::a9fe:a9fe', []];

        yield '6to4 metadata literal' => ['2002:a9fe:a9fe::', []];

        yield 'Oracle Cloud IPv6 metadata literal' => ['fd00:c1::a9fe:a9fe', []];

        yield 'local-use NAT64 metadata literal, /48 layout' => ['64:ff9b:1:a9fe:a9:fe00::', []];

        yield 'local-use NAT64 metadata literal, /56 layout' => ['64:ff9b:1:a9:fe:a9fe::', []];

        yield 'local-use NAT64 metadata literal, /64 layout' => ['64:ff9b:1:0:a9:fea9:fe00:0', []];

        yield 'local-use NAT64 prefix with no address' => ['64:ff9b:1::', []];

        // Reads 8.8.8.8 in the /96 layout and 169.254.169.254 for a /48
        // translator that ignores the "u" octet, which RFC 6052 requires zero.
        yield 'local-use NAT64 address with a non-zero u octet' => ['64:ff9b:1:a9fe:1a9:fe00:808:808', []];

        yield 'name with a metadata answer' => ['proxy.example', ['10.0.0.5', '169.254.169.254']];
    }

    #[Test]
    public function aPrivateOrLoopbackProxyIsAccepted(): void
    {
        foreach (['10.20.30.40', '127.0.0.1', '::1', 'fd12::1', '::ffff:10.20.30.40', '2002:0a14:1e28::', '64:ff9b:1::a14:1e28', '64:ff9b:1:a14:1e:2800::', '64:ff9b:1:abcd::a14:1e28'] as $proxyHost) {
            $cfg = $this->cfg();
            $cfg->proxyhost = $proxyHost;
            $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => [], $cfg);

            self::assertSame([$proxyHost], $guard->resolveProxy($proxyHost));
        }
    }

    #[Test]
    public function theFirstAddressOfANameIsTheOneConnectedToAndNoAddressIsRefused(): void
    {
        // ProxyResolvingDestinationGuardInterface: for a name, the client
        // connects to the first IP address returned, so the order is the
        // resolver's; an answer without an IP address is refused.
        $cfg = $this->cfg();
        $answers = ['proxy.example' => ['10.0.0.6', 'not-an-ip', '10.0.0.5']];
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => $answers[$host] ?? [], $cfg);

        self::assertSame(['10.0.0.6', '10.0.0.5'], $guard->resolveProxy('proxy.example'));

        $answers['proxy.example'] = ['not-an-ip'];
        $empty = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => $answers[$host] ?? [], $cfg);
        $this->expectException(MoodleTransportException::class);
        $empty->resolveProxy('proxy.example');
    }

    #[Test]
    public function aFullyQualifiedProxyNameIsTheSameProxy(): void
    {
        $cfg = $this->cfg();
        $cfg->proxyhost = 'Proxy.Example.';

        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => ['10.20.30.40'], $cfg);

        self::assertSame(['10.20.30.40'], $guard->resolveProxy('proxy.example'));
        self::assertSame(['10.20.30.40'], $guard->resolveProxy('proxy.example.'));
    }

    #[Test]
    public function aHostInProxyBypassGetsTheFullRules(): void
    {
        $cfg = $this->cfg();
        $cfg->proxybypass = '*.direct.example';

        $guard = $this->guard($cfg);

        $client = $this->proxiedClient($guard, [], '93.184.216.34');
        self::assertSame('ok', $client->request('GET', 'https://api.direct.example/')->getContent());
        self::assertSame(['api.direct.example' => '93.184.216.34'], $this->reached[0][1]['resolve']);

        $this->reached = [];
        $this->expectException(TransportExceptionInterface::class);
        $this->proxiedClient($guard, [], '93.184.216.77')->request('GET', 'https://api.direct.example/')->getContent();
    }

    #[Test]
    public function aGuardThatProxiesAndAClientThatDoesNotRefuseTheRequest(): void
    {
        $client = new GuardedHttpClient($this->inner([], '93.184.216.34'), $this->guard($this->cfg()));

        $this->expectException(TransportExceptionInterface::class);
        $client->request('GET', 'https://far.example/')->getContent();
    }

    #[Test]
    public function aClientThatProxiesAndAGuardThatDoesNotRefuseTheRequest(): void
    {
        $client = (new GuardedHttpClient($this->inner([], self::PROXY_IP), $this->guard(null)))
            ->withOptions(['proxy' => 'http://proxy.example:3128', 'no_proxy' => '']);

        $this->expectException(TransportExceptionInterface::class);
        $client->request('GET', 'https://far.example/')->getContent();
    }

    #[Test]
    public function assertConnectedRunsOnEveryReportedPrimaryIp(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (string $host): array => ['one.example' => ['93.184.216.34'], 'two.example' => ['93.184.216.35']][$host] ?? []);
        $client = new GuardedHttpClient($this->inner(['one.example' => 'https://two.example/'], null, ['one.example' => '93.184.216.34', 'two.example' => '93.184.216.35']), $guard);

        self::assertSame('ok', $client->request('GET', 'https://one.example/')->getContent());

        // The second hop reports an address that was not pinned for its host.
        $client = new GuardedHttpClient($this->inner(['one.example' => 'https://two.example/'], null, ['one.example' => '93.184.216.34', 'two.example' => '93.184.216.99']), $guard);

        $this->expectException(TransportExceptionInterface::class);
        $client->request('GET', 'https://one.example/')->getContent();
    }

    #[Test]
    public function theBootstrapClientAndGuardAgreeOnTheProxy(): void
    {
        $guard = $this->guard($this->cfg());
        $client = MoodleBootstrap::httpClient($guard);

        self::assertInstanceOf(GuardedHttpClient::class, $client);
        self::assertSame('', $guard->pin('far.example', 'https://far.example/'));
    }

    private function cfg(): stdClass
    {
        $cfg = new stdClass();
        $cfg->proxyhost = 'proxy.example';
        $cfg->proxyport = 3128;
        $cfg->proxytype = 'HTTP';
        $cfg->proxybypass = '';

        return $cfg;
    }

    /**
     * @param list<string> $blocked
     */
    private function guard(?object $cfg, array $blocked = []): MoodleDestinationGuard
    {
        return new MoodleDestinationGuard(new FakeCurlSecurityHelper($blocked), static fn (): array => [], static fn (string $host): array => 'proxy.example' === $host ? [self::PROXY_IP] : ['93.184.216.34'], $cfg);
    }

    /**
     * @param array<string, string> $redirects
     */
    private function proxiedClient(MoodleDestinationGuard $guard, array $redirects, string $primaryIp): GuardedHttpClient
    {
        return (new GuardedHttpClient($this->inner($redirects, $primaryIp), $guard))->withOptions($guard->clientOptions());
    }

    /**
     * @param array<string, string> $redirects
     * @param array<string, string> $primaryIps host => primary_ip reported for it
     */
    private function inner(array $redirects, ?string $primaryIp, array $primaryIps = []): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url, array $options) use ($redirects, $primaryIp, $primaryIps): MockResponse {
            $this->reached[] = [$url, $options];
            $host = (string) parse_url($url, PHP_URL_HOST);
            $ip = $primaryIps[$host] ?? $primaryIp;
            $info = null !== $ip ? ['primary_ip' => $ip] : [];

            return isset($redirects[$host])
                ? new MockResponse('', ['http_code' => 302, 'redirect_url' => $redirects[$host]] + $info)
                : new MockResponse('ok', $info);
        });
    }
}
