<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The native router bridge through Moodle's real router: the same framework
 * route answers by the plugin entry and by r.php (live from 4.5); a bearer
 * header alone never opens it nor runs a state-changing route; from Moodle
 * 5.3 Moodle intercepts a bearer request, from 4.5 to 5.2 a bearer header with
 * a session is ignored by the framework; a CORS preflight never reaches it.
 *
 * @internal
 */
#[CoversNothing]
final class RouterBridgeMoodleRouterTest extends MoodleSiteTestCase
{
    private const string ENTRY = '/local/fixtureone/index.php/api/hello';

    private const string NATIVE = '/r.php/api/rest/v2/local_fixtureone/hello';

    private const string ANSWER = 'local_fixtureone:hello';

    private const string NATIVE_COUNTER = '/r.php/api/rest/v2/local_fixtureone/counter';

    protected function tearDown(): void
    {
        unset_config(FixturePageController::COUNTER_KEY, 'local_fixtureone');
        parent::tearDown();
    }

    #[Test]
    public function theSameRouteAnswersByThePluginEntryAndByRphp(): void
    {
        $browser = $this->browserAs([]);
        $entry = $browser->get(self::ENTRY);
        self::assertSame(200, $entry->status, $entry->body);
        self::assertSame(self::ANSWER, $entry->body);

        // Moodle's router (4.5 included) discovers the plugin's route\api
        // classes, so r.php reaches the same framework route on every
        // version of the range.
        $native = $browser->get(self::NATIVE);
        self::assertSame(200, $native->status, $native->body);
        self::assertSame(self::ANSWER, $native->body);
    }

    #[Test]
    public function aBearerHeaderAloneNeverOpensTheNativeRoute(): void
    {
        $browser = SiteBrowser::forSite();
        $headers = ['Authorization' => 'Bearer ' . bin2hex(random_bytes(16))];

        $answer = $browser->get(self::NATIVE, $headers);
        self::assertContains($answer->status, [302, 303, 401, 403, 404], $answer->body);
        self::assertNotSame(self::ANSWER, $answer->body);

        // The state-changing route does not run either.
        $post = $browser->post(self::NATIVE_COUNTER, ['value' => '1'], $headers);
        self::assertContains($post->status, [302, 303, 401, 403, 404], $post->body);
        self::assertSame(0, FixturePageController::counter('local_fixtureone'));
    }

    /**
     * Moodle 5.3's API authentication middleware reads the bearer header and
     * answers on r.php itself, even with a session. From 4.5 to 5.2 Moodle does
     * not read it (5.0 to 5.2 ship the middleware, which only checks the
     * cookie login): the header reaches the framework, which ignores it for a
     * session request and serves the session's user.
     */
    #[Test]
    public function aBearerRequestWithASessionIsInterceptedFrom53AndIgnoredBefore(): void
    {
        global $CFG;

        $answer = $this->browserAs([])->get(self::NATIVE, ['Authorization' => 'Bearer ' . bin2hex(random_bytes(16))]);

        if ((int) $CFG->branch >= 503) {
            self::assertNotSame(200, $answer->status, $answer->body);
            self::assertNotSame(self::ANSWER, $answer->body);

            return;
        }

        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame(self::ANSWER, $answer->body);
    }

    #[Test]
    public function aPreflightNeverReachesTheFramework(): void
    {
        $answer = $this->browserAs([])->send('OPTIONS', self::NATIVE, null, [
            'Origin' => 'https://elsewhere.example',
            'Access-Control-Request-Method' => 'GET',
        ]);

        self::assertNotSame(self::ANSWER, $answer->body);
        // Whatever Moodle answers, the framework's CORS rules never ran: it
        // sets no credentials header on a preflight.
        self::assertNull($answer->header('access-control-allow-credentials'));
    }
}
