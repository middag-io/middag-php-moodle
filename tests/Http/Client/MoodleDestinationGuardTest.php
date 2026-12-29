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

use Closure;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Exception\MoodleTransportException;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use Middag\Moodle\Tests\Http\Client\Fixture\ResolvingCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;

/**
 * A URL blocked by Moodle's `curl_security_helper` or by a plugin helper is
 * refused with `MoodleTransportException` on the first request and on every
 * redirect hop, before the inner client is asked for it.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleDestinationGuardTest extends TestCase
{
    /** @var list<string> */
    private array $reached = [];

    #[Test]
    public function aUrlBlockedByMoodleIsRefusedOnTheFirstRequest(): void
    {
        $helper = new FakeCurlSecurityHelper(['blocked.example']);
        $client = $this->client($helper, static fn (): array => [], []);

        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://blocked.example/x')->getContent());
        self::assertSame([], $this->reached);
        self::assertSame(['https://blocked.example/x'], $helper->asked);
    }

    #[Test]
    public function aUrlBlockedByMoodleIsRefusedOnEveryRedirectHop(): void
    {
        $helper = new FakeCurlSecurityHelper(['blocked.example']);
        $client = $this->client($helper, static fn (): array => [], [
            'one.example' => 'https://two.example/',
            'two.example' => 'https://blocked.example/admin',
        ]);

        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://one.example/')->getContent());
        self::assertSame(['https://one.example/', 'https://two.example/'], $this->reached);
        self::assertContains('https://blocked.example/admin', $helper->asked);
    }

    #[Test]
    public function aUrlBlockedByAPluginHelperIsRefusedOnEveryHop(): void
    {
        $plugin = new FakeCurlSecurityHelper(['plugin-blocked.example']);
        $client = $this->client(new FakeCurlSecurityHelper(), static fn (): array => [$plugin], [
            'one.example' => 'https://plugin-blocked.example/',
        ]);

        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://one.example/')->getContent());
        self::assertSame(['https://one.example/'], $this->reached);
        self::assertSame(['https://one.example/', 'https://plugin-blocked.example/'], $plugin->asked);

        $this->reached = [];
        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://plugin-blocked.example/')->getContent());
        self::assertSame([], $this->reached);
    }

    #[Test]
    public function everyPluginHelperIsAsked(): void
    {
        $first = new FakeCurlSecurityHelper();
        $second = new FakeCurlSecurityHelper(['second.example']);
        $client = $this->client(new FakeCurlSecurityHelper(), static fn (): array => [$first, 'not a helper', $second], []);

        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://second.example/')->getContent());
        self::assertSame(['https://second.example/'], $first->asked);
    }

    #[Test]
    public function aFailingPluginHelperRefusesTheRequest(): void
    {
        $client = $this->client(new FakeCurlSecurityHelper(), static function (): array {
            throw new RuntimeException('plugin broke');
        }, []);

        $this->assertRefusedByMoodle(static fn (): string => $client->request('GET', 'https://any.example/')->getContent());
        self::assertSame([], $this->reached);
    }

    #[Test]
    public function aNameThatResolvesToABlockedAddressIsRefused(): void
    {
        $guard = new MoodleDestinationGuard($this->openHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34', '10.0.0.8']);

        $this->expectException(MoodleTransportException::class);
        $guard->pin('mixed.example', 'https://mixed.example/');
    }

    #[Test]
    #[TestWith(['https://[fd00::1]/'])]
    #[TestWith(['https://[fe80::1]/'])]
    #[TestWith(['https://[::ffff:10.0.0.1]/'])]
    #[TestWith(['https://10.1.2.3/'])]
    #[TestWith(['https://a-name.example/'])]
    public function anAddressThatIsNotPublicIsRefusedWhateverTheListOfTheSiteSays(string $url): void
    {
        $guard = new MoodleDestinationGuard($this->openHelper(), static fn (): array => [], static fn (): array => ['fd00::1']);

        $this->expectException(MoodleTransportException::class);
        $this->expectExceptionMessageMatches('/ is not a public one| that is not public /');
        $guard->pin((string) parse_url($url, PHP_URL_HOST), $url);
    }

    #[Test]
    public function anAddressThatTheHelperOfTheSiteReportsIsCheckedToo(): void
    {
        $guard = new MoodleDestinationGuard(new ResolvingCurlSecurityHelper(['a-name.example:443:10.0.0.8']), static fn (): array => [], static fn (): array => ['93.184.216.34']);

        $this->expectException(MoodleTransportException::class);
        $this->expectExceptionMessage('is not a public one');
        $guard->pin('a-name.example', 'https://a-name.example/');
    }

    #[Test]
    public function anUnresolvableNameIsRefused(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => []);

        $this->expectException(MoodleTransportException::class);
        $guard->pin('nowhere.example', 'https://nowhere.example/');
    }

    #[Test]
    public function aSchemeOtherThanHttpIsRefused(): void
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']);

        $this->expectException(MoodleTransportException::class);
        $guard->pin('files.example', 'ftp://files.example/');
    }

    #[Test]
    public function withoutMoodlesHelperTheGuardIsNotBuilt(): void
    {
        $this->expectException(MoodleTransportException::class);
        MoodleDestinationGuard::fromMoodle();
    }

    /**
     * The list of the site lets everything pass: what refuses is the rule of the library.
     */
    private function openHelper(): FakeCurlSecurityHelper
    {
        return new class extends FakeCurlSecurityHelper {
            public function url_is_blocked($url): bool
            {
                return false;
            }
        };
    }

    /**
     * @param Closure(): iterable<mixed> $plugins
     * @param array<string, string>      $redirects
     */
    private function client(FakeCurlSecurityHelper $helper, Closure $plugins, array $redirects): GuardedHttpClient
    {
        $guard = new MoodleDestinationGuard($helper, $plugins, static fn (): array => ['93.184.216.34']);

        return new GuardedHttpClient(new MockHttpClient(function (string $method, string $url) use ($redirects): MockResponse {
            $this->reached[] = $url;
            $host = (string) parse_url($url, PHP_URL_HOST);

            return isset($redirects[$host])
                ? new MockResponse('', ['http_code' => 302, 'redirect_url' => $redirects[$host]])
                : new MockResponse('ok');
        }), $guard);
    }

    private function assertRefusedByMoodle(Closure $call): void
    {
        try {
            $call();
        } catch (TransportExceptionInterface $transportException) {
            for ($e = $transportException; $e instanceof Throwable; $e = $e->getPrevious()) {
                if ($e instanceof MoodleTransportException) {
                    $this->addToAssertionCount(1);

                    return;
                }
            }

            self::fail('The refusal is not a MoodleTransportException: ' . $transportException::class);
        }

        self::fail('The request was not refused.');
    }
}
