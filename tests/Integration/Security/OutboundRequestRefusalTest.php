<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Security;

use core\files\curl_security_helper;
use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Http\Client\OutsideTransactionHttpClient;
use Middag\Moodle\Exception\MoodleTransportException;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The plugin's outbound HTTP client, as the composition binds it, refuses
 * internal destinations in a real Moodle: the decision is Moodle's own
 * curl_security_helper with the site's blocked hosts, not a stub.
 *
 * @internal
 */
final class OutboundRequestRefusalTest extends MoodleSiteTestCase
{
    #[Test]
    #[DataProvider('internalDestinations')]
    public function theSiteHelperBlocksTheDestination(string $url): void
    {
        self::assertTrue((new curl_security_helper())->url_is_blocked($url), 'the site must block ' . $url);
    }

    #[Test]
    #[DataProvider('internalDestinations')]
    public function thePluginClientRefusesTheDestination(string $url): void
    {
        $client = FixtureOne::get(HttpClientInterface::class);
        // The guarded client, under the one that sends the id of the request and the one that refuses inside a transaction.
        self::assertInstanceOf(OutsideTransactionHttpClient::class, $client);

        try {
            $client->request('GET', $url)->getStatusCode();
            self::fail('the request to ' . $url . ' was not refused');
        } catch (MoodleTransportException $moodleTransportException) {
            // The refusal before any connection: Moodle's blocked hosts check on the URL.
            self::assertSame(sprintf('"%s" is blocked by Moodle\'s cURL blocked hosts or allowed ports.', $url), $moodleTransportException->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function internalDestinations(): iterable
    {
        yield 'loopback' => ['https://127.0.0.1/'];

        yield 'cloud metadata' => ['https://169.254.169.254/latest/meta-data/'];
    }
}
