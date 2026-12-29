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
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use Middag\Moodle\Tests\Http\Client\Fixture\ResolvingCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * The address that was checked is pinned through `resolve` on the first
 * request and on each redirect hop, and DNS is not asked after the check.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleDestinationGuardPinTest extends TestCase
{
    /** @var list<array{string, array<string, mixed>}> */
    private array $reached = [];

    #[Test]
    public function theAddressMoodlesCheckResolvedIsPinnedOnEveryHop(): void
    {
        $helper = new ResolvingCurlSecurityHelper(['one.example:80:93.184.216.34,93.184.216.99', 'TWO.example:443:93.184.216.35']);
        $asked = [];
        $guard = new MoodleDestinationGuard($helper, static fn (): array => [], static function (string $host) use (&$asked): array {
            $asked[] = $host;

            return ['10.0.0.1'];
        });

        $this->client($guard, ['one.example' => 'https://two.example/b'])->request('GET', 'https://one.example/a')->getContent();

        self::assertCount(2, $this->reached);
        self::assertSame(['one.example' => '93.184.216.34'], $this->reached[0][1]['resolve']);
        self::assertSame(['two.example' => '93.184.216.35'], $this->reached[1][1]['resolve']);
        self::assertSame([], $asked, "DNS was asked again after Moodle's check");
    }

    #[Test]
    public function withoutAResolveReportEveryAnswerIsCheckedAsALiteralAndTheFirstIsPinned(): void
    {
        $helper = new FakeCurlSecurityHelper();
        $guard = new MoodleDestinationGuard($helper, static fn (): array => [], static fn (string $host): array => 'one.example' === $host ? ['93.184.216.34', '2606:2800:220:1::1'] : ['93.184.216.36']);

        $this->client($guard, ['one.example' => 'https://three.example:8443/c'])->request('GET', 'https://one.example/a')->getContent();

        self::assertSame(['one.example' => '93.184.216.34'], $this->reached[0][1]['resolve']);
        self::assertSame(['three.example' => '93.184.216.36'], $this->reached[1][1]['resolve']);
        self::assertContains('https://93.184.216.34:443/a', $helper->asked);
        self::assertContains('https://[2606:2800:220:1::1]:443/a', $helper->asked);
        self::assertContains('https://93.184.216.36:8443/c', $helper->asked);
    }

    #[Test]
    public function aRedirectFromHttpsToHttpIsRefusedBeforeTheHopIsChecked(): void
    {
        $helper = new FakeCurlSecurityHelper();
        $guard = new MoodleDestinationGuard($helper, static fn (): array => [], static fn (string $host): array => ['93.184.216.34']);

        try {
            $this->client($guard, ['one.example' => 'http://one.example/plain'])->request('GET', 'https://one.example/a')->getContent();
            self::fail('the downgrade was followed');
        } catch (TransportExceptionInterface $transportException) {
            self::assertStringContainsString('leaves HTTPS for HTTP', $transportException->getMessage());
        }

        self::assertCount(1, $this->reached);
        self::assertNotContains('https://93.184.216.34:443/plain', $helper->asked);
    }

    #[Test]
    public function aSecondPrivateAnswerOnARedirectToTheSameHostIsRefused(): void
    {
        $answers = [['93.184.216.34'], ['10.0.0.7']];
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static function () use (&$answers): array {
            return array_shift($answers) ?? ['10.0.0.7'];
        });

        try {
            $this->client($guard, ['rebind.example' => 'https://rebind.example/again'])->request('GET', 'https://rebind.example/')->getContent();
            self::fail('The rebinding answer was used.');
        } catch (TransportExceptionInterface) {
            self::assertCount(1, $this->reached);
            self::assertSame(['rebind.example' => '93.184.216.34'], $this->reached[0][1]['resolve']);
        }
    }

    #[Test]
    public function aLiteralAddressIsReturnedAsIsAndNotPinned(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['10.0.0.1']);

        self::assertSame('93.184.216.34', $guard->pin('93.184.216.34', 'https://93.184.216.34/'));
        self::assertSame('2606:2800:220:1::1', $guard->pin('[2606:2800:220:1::1]', 'https://[2606:2800:220:1::1]/'));

        $this->client($guard, [])->request('GET', 'https://93.184.216.34/')->getContent();
        self::assertSame([], $this->reached[0][1]['resolve'] ?? []);
    }

    #[Test]
    public function aCallerResolveEntryNeverReachesTheTransport(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']);

        $this->client($guard, [])->request('GET', 'https://first.example/', ['resolve' => ['first.example' => '127.0.0.1']])->getContent();

        self::assertSame(['first.example' => '93.184.216.34'], $this->reached[0][1]['resolve']);
    }

    #[Test]
    public function theConnectedAddressMustBeTheOnePinnedForTheHost(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']);
        $guard->pin('pinned.example', 'https://pinned.example/');

        $guard->assertConnected('93.184.216.34', 'https://pinned.example/');
        $guard->assertConnected('93.184.216.34', 'https://PINNED.example./other');

        foreach (['93.184.216.35', '10.0.0.1', 'not-an-ip'] as $ip) {
            try {
                $guard->assertConnected($ip, 'https://pinned.example/');
                self::fail($ip . ' was accepted.');
            } catch (MoodleTransportException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('93.184.216.34', 'https://never-pinned.example/');
    }

    #[Test]
    public function anIpv6LiteralIsCanonicalInPinAndAssertConnected(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => []);

        self::assertSame('2606:2800:220:1::1', $guard->pin('[2606:2800:0220:0001:0:0:0:1]', 'https://[2606:2800:0220:0001:0:0:0:1]/'));
        $guard->assertConnected('2606:2800:220:1:0::1', 'https://[2606:2800:220:1::1]/');
        $guard->assertConnected('[2606:2800:220:1::1]', 'https://[2606:2800:0220:0001::1]/');

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('2606:2800:220:1::2', 'https://[2606:2800:220:1::1]/');
    }

    #[Test]
    public function twoRequestsInFlightToOneHostEachConnectToTheirOwnPin(): void
    {
        $answers = [['93.184.216.34'], ['93.184.216.35']];
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static function () use (&$answers): array {
            return array_shift($answers) ?? [];
        });

        self::assertSame('93.184.216.34', $guard->pin('rr.example', 'https://rr.example/a'));
        self::assertSame('93.184.216.35', $guard->pin('rr.example', 'https://rr.example/b'));

        $guard->assertConnected('93.184.216.34', 'https://rr.example/a');
        $guard->assertConnected('93.184.216.35', 'https://rr.example/b');

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('93.184.216.36', 'https://rr.example/a');
    }

    #[Test]
    public function thePinsOfAHostAreCappedOldestFirst(): void
    {
        $answers = array_map(static fn (int $i): array => ['93.184.216.' . (10 + $i)], range(0, 8));
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static function () use (&$answers): array {
            return array_shift($answers) ?? [];
        });

        for ($i = 0; $i <= 8; ++$i) {
            $guard->pin('many.example', 'https://many.example/');
        }

        $pinned = (new ReflectionProperty(MoodleDestinationGuard::class, 'pinned'))->getValue($guard);
        self::assertCount(8, $pinned['many.example']);
        $guard->assertConnected('93.184.216.18', 'https://many.example/');
        $guard->assertConnected('93.184.216.11', 'https://many.example/');

        $this->expectException(MoodleTransportException::class);
        $guard->assertConnected('93.184.216.10', 'https://many.example/');
    }

    #[Test]
    public function theHelpersSeeTheHostWithoutItsTrailingDot(): void
    {
        $helper = new FakeCurlSecurityHelper(['blocked.example']);
        $plugin = new FakeCurlSecurityHelper();
        $guard = new MoodleDestinationGuard($helper, static fn (): array => [$plugin], static fn (): array => ['93.184.216.34']);

        $guard->pin('fine.example.', 'https://user@FINE.example.:8443/a.b?x=fine.example.');
        self::assertSame('https://user@FINE.example:8443/a.b?x=fine.example.', $helper->asked[0]);
        self::assertSame('https://user@FINE.example:8443/a.b?x=fine.example.', $plugin->asked[0]);

        $this->expectException(MoodleTransportException::class);
        $guard->pin('blocked.example.', 'https://blocked.example./');
    }

    /**
     * @param array<string, string> $redirects
     */
    private function client(MoodleDestinationGuard $guard, array $redirects): GuardedHttpClient
    {
        return new GuardedHttpClient(new MockHttpClient(function (string $method, string $url, array $options) use ($redirects): MockResponse {
            $this->reached[] = [$url, $options];
            $host = (string) parse_url($url, PHP_URL_HOST);

            return isset($redirects[$host])
                ? new MockResponse('', ['http_code' => 302, 'redirect_url' => $redirects[$host]])
                : new MockResponse('ok');
        }), $guard);
    }
}
