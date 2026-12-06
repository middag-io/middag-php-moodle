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

use curl_security_helper;
use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Moodle\Exception\MoodleTransportException;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The product's outbound HTTP client, as the composition binds it, refuses
 * internal destinations in a real Moodle: the decision is Moodle's own
 * curl_security_helper with the site's blocked hosts, not a stub.
 *
 * @internal
 */
#[CoversNothing]
final class OutboundRequestRefusalTest extends MoodleSiteTestCase
{
    protected function setUp(): void
    {
        global $CFG;

        parent::setUp();

        // Moodle's curl class and its security helper.
        require_once $CFG->libdir . '/filelib.php';
    }

    #[Test]
    #[DataProvider('internalDestinations')]
    public function theSiteHelperBlocksTheDestination(string $url): void
    {
        self::assertTrue((new curl_security_helper())->url_is_blocked($url), 'the site must block ' . $url);
    }

    #[Test]
    #[DataProvider('internalDestinations')]
    public function theProductClientRefusesTheDestination(string $url): void
    {
        $client = FixtureOne::get(HttpClientInterface::class);
        self::assertInstanceOf(GuardedHttpClient::class, $client);

        try {
            $client->request('GET', $url)->getStatusCode();
            self::fail('the request to ' . $url . ' was not refused');
        } catch (MoodleTransportException $moodleTransportException) {
            self::assertStringContainsString(parse_url($url, PHP_URL_HOST), $moodleTransportException->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function internalDestinations(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/'];

        yield 'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'];
    }
}
