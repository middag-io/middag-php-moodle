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

use Middag\Moodle\Tests\Integration\Fixture\HttpAnswer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The fixture's cookieless entry (`api.php`, NO_MOODLE_COOKIES before
 * config.php) on the served site: a token of the product's own service, made
 * by Moodle's token API, is the credential, and every check Moodle makes on a
 * token still refuses it. Moodle's REST server runs the product's external
 * function with the same token.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleWebServiceEntryIntegrationTest extends MoodleSiteTestCase
{
    public const string ENTRY = '/local/fixtureone/api.php/api/hello';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableWebServices();
    }

    #[Test]
    public function aTokenOfTheProductsServiceIsTheCredential(): void
    {
        $user = $this->userWith([]);

        self::assertAnswers(self::withToken($this->tokenFor($user, 'local_fixtureone')));

        // Another product's service, and no token at all, are no credential.
        self::assertRefused(self::withToken($this->tokenFor($user, 'local_fixturetwo')));
        self::assertRefused(SiteBrowser::forSite()->get(self::ENTRY, ['Accept' => 'application/json']));
    }

    #[Test]
    public function moodleTokenChecksStillApply(): void
    {
        global $DB;

        $user = $this->userWith([]);

        // Expired.
        $expired = $this->tokenFor($user, 'local_fixtureone');
        $DB->set_field('external_tokens', 'validuntil', time() - 60, ['token' => $expired]);
        self::assertRefused(self::withToken($expired));

        // Bound to an address the request does not come from.
        self::assertRefused(self::withToken($this->tokenFor($user, 'local_fixtureone', 0, '192.0.2.0/24')));

        // The service disabled.
        $token = $this->tokenFor($user, 'local_fixtureone');
        $DB->set_field('external_services', 'enabled', 0, ['shortname' => 'fixtureone_api']);

        try {
            self::assertRefused(self::withToken($token));
        } finally {
            $DB->set_field('external_services', 'enabled', 1, ['shortname' => 'fixtureone_api']);
        }

        self::assertAnswers(self::withToken($token));

        // The user suspended.
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        self::assertRefused(self::withToken($token));
    }

    #[Test]
    public function theRestServerRunsTheProductsFunctionWithTheToken(): void
    {
        $token = $this->tokenFor($this->userWith(['webservice/rest:use']), 'local_fixtureone');

        self::assertSame(['component' => 'local_fixtureone', 'outcome' => 'Granted'], self::restCall($token, 'local_fixtureone_component'));
    }

    /**
     * One call of Moodle's REST server, decoded.
     *
     * @return array<mixed>
     */
    public static function restCall(string $token, string $function): array
    {
        $answer = SiteBrowser::forSite()->post('/webservice/rest/server.php', [
            'wstoken' => $token,
            'wsfunction' => $function,
            'moodlewsrestformat' => 'json',
        ]);
        self::assertSame(200, $answer->status, $answer->body);

        return $answer->json();
    }

    public static function withToken(string $token): HttpAnswer
    {
        return SiteBrowser::forSite()->get(self::ENTRY, ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']);
    }

    public static function assertAnswers(HttpAnswer $answer): void
    {
        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame('local_fixtureone:hello', $answer->body);
    }

    public static function assertRefused(HttpAnswer $answer): void
    {
        self::assertSame(401, $answer->status, $answer->body);
        self::assertStringNotContainsString('local_fixtureone:hello', $answer->body);
    }
}
