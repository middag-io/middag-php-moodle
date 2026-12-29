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
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * `max_duration` bounds the whole call: the redirect hops of one call share
 * one budget instead of each getting a fresh one.
 *
 * @internal
 */
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleHttpClientTotalDurationTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $options = [];

    #[Test]
    public function aLaterHopGetsOnlyWhatIsLeftOfTheBudget(): void
    {
        $this->client(2.0)->request('GET', 'https://one.example/', ['max_duration' => 5.0])->getContent();

        self::assertCount(2, $this->options);
        self::assertSame(5.0, $this->options[0]['max_duration']);
        self::assertLessThanOrEqual(3.0, $this->options[1]['max_duration']);
        self::assertGreaterThan(2.5, $this->options[1]['max_duration']);
    }

    #[Test]
    public function aSpentBudgetStopsTheNextHop(): void
    {
        $client = $this->client(1.0);

        try {
            $client->request('GET', 'https://one.example/', ['max_duration' => 0.5])->getContent();
            self::fail('The next hop got a fresh budget.');
        } catch (TransportExceptionInterface $transportException) {
            self::assertStringContainsString('Max duration', $transportException->getMessage());
            self::assertCount(1, $this->options);
        }
    }

    private function client(float $firstHopTime): GuardedHttpClient
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']);

        return new GuardedHttpClient(new MockHttpClient(function (string $method, string $url, array $options) use ($firstHopTime): MockResponse {
            $this->options[] = $options;

            return 'one.example' === parse_url($url, PHP_URL_HOST)
                ? new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://two.example/', 'total_time' => $firstHopTime])
                : new MockResponse('ok');
        }), $guard);
    }
}
