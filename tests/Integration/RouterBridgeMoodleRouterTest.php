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

use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The native router bridge through Moodle's real router: the same framework
 * route answers by the plugin entry and by r.php (live from 4.5); a bearer
 * header alone never opens it; where core ships its API authentication
 * middleware Moodle intercepts a bearer request, elsewhere a bearer header
 * with a session is ignored; a CORS preflight never reaches the framework.
 *
 * @internal
 */
#[CoversNothing]
final class RouterBridgeMoodleRouterTest extends MoodleSiteTestCase
{
    private const string ENTRY = '/local/fixtureone/index.php/api/hello';

    private const string NATIVE = '/r.php/api/rest/v2/local_fixtureone/hello';

    private const string ANSWER = 'local_fixtureone:hello';

    private const string BEARER_MIDDLEWARE = 'core\router\middleware\moodle_api_authentication_middleware';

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
        $answer = SiteBrowser::forSite()->get(self::NATIVE, ['Authorization' => 'Bearer integration-not-a-token']);

        self::assertNotSame(self::ANSWER, $answer->body);
    }

    /**
     * Where core ships its API authentication middleware (5.3), Moodle
     * answers a bearer request on r.php itself, even with a session.
     */
    #[Test]
    public function aBearerRequestIsInterceptedByMoodle(): void
    {
        if (!$this->coreInterceptsBearer()) {
            self::assertFalse(class_exists(self::BEARER_MIDDLEWARE), 'no bearer interception expected without the middleware');

            return;
        }

        $answer = $this->browserAs([])->get(self::NATIVE, ['Authorization' => 'Bearer integration-not-a-token']);
        self::assertNotSame(self::ANSWER, $answer->body);
        self::assertNotSame(200, $answer->status);
    }

    /**
     * Without that middleware (4.5) the header reaches the framework, which
     * ignores it for a session request: the session's user is served.
     */
    #[Test]
    public function aBearerHeaderWithASessionIsIgnoredWithoutTheMiddleware(): void
    {
        if ($this->coreInterceptsBearer()) {
            self::assertTrue(class_exists(self::BEARER_MIDDLEWARE));

            return;
        }

        $answer = $this->browserAs([])->get(self::NATIVE, ['Authorization' => 'Bearer integration-not-a-token']);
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

    private function coreInterceptsBearer(): bool
    {
        return class_exists(self::BEARER_MIDDLEWARE);
    }
}
