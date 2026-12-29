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
use Middag\Framework\Http\HttpClientFactory;
use Middag\Moodle\Exception\MoodleTransportException;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Tests\Http\Client\Fixture\FakeCurlSecurityHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\Exception\ServerException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Failure rules: a refusal is a `MoodleTransportException`, which is a
 * `TransportExceptionInterface`; a 4xx or 5xx throws at `getContent()`; no
 * call answers `null`.
 *
 * @internal
 */
#[CoversClass(MoodleTransportException::class)]
#[CoversClass(MoodleDestinationGuard::class)]
final class MoodleHttpClientFailureRulesTest extends TestCase
{
    #[Test]
    public function aRefusalIsATransportException(): void
    {
        self::assertInstanceOf(TransportExceptionInterface::class, new MoodleTransportException('refused'));

        try {
            $this->client(new MockResponse('ok'))->request('GET', 'https://127.0.0.1/');
            self::fail('The refused destination returned.');
        } catch (TransportExceptionInterface $transportException) {
            self::assertInstanceOf(MoodleTransportException::class, $transportException);
        }
    }

    #[Test]
    public function a4xxThrowsAtGetContent(): void
    {
        $response = $this->client(new MockResponse('{"error":"nope"}', ['http_code' => 404]))->request('GET', 'https://api.example/');

        try {
            $response->getContent();
            self::fail('A 404 returned content.');
        } catch (ClientException $clientException) {
            self::assertSame(404, $clientException->getResponse()->getStatusCode());
        }

        self::assertSame('{"error":"nope"}', $response->getContent(false));
    }

    #[Test]
    public function a5xxThrowsAtGetContent(): void
    {
        $this->expectException(ServerException::class);
        $this->client(new MockResponse('down', ['http_code' => 503]))->request('GET', 'https://api.example/')->getContent();
    }

    #[Test]
    public function a4xxAfterARedirectThrowsAtGetContent(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 302, 'redirect_url' => 'https://two.example/']), new MockResponse('', ['http_code' => 403]));

        $this->expectException(ClientException::class);
        $client->request('GET', 'https://one.example/')->getContent();
    }

    #[Test]
    public function aTransportFailureThrows(): void
    {
        $this->expectException(TransportExceptionInterface::class);
        $this->client(new MockResponse('', ['error' => 'connection reset']))->request('GET', 'https://api.example/')->getContent();
    }

    #[Test]
    public function thePsr18ViewThrowsForARefusalAndNeverAnswersNull(): void
    {
        $psr = HttpClientFactory::createPsr18($this->client(new MockResponse('ok')));

        $this->expectException(ClientExceptionInterface::class);
        $psr->sendRequest($psr->createRequest('GET', 'https://169.254.169.254/latest/meta-data/'));
    }

    private function client(MockResponse ...$responses): GuardedHttpClient
    {
        $guard = new MoodleDestinationGuard(new FakeCurlSecurityHelper(), static fn (): array => [], static fn (): array => ['93.184.216.34']);

        return new GuardedHttpClient(new MockHttpClient($responses), $guard);
    }
}
