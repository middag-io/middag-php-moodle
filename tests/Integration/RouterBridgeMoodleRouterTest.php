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

use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The native router bridge through Moodle's real router: on 5.1+ the same
 * framework route answers by the plugin entry and by r.php; a bearer request
 * and a CORS preflight on r.php never reach the framework. Below 5.1 the
 * bridge is off and r.php serves nothing of the product.
 *
 * @internal
 */
#[CoversNothing]
final class RouterBridgeMoodleRouterTest extends MoodleSiteTestCase
{
    private const string ENTRY = '/local/fixtureone/index.php/api/hello';

    private const string NATIVE = '/r.php/api/rest/v2/local_fixtureone/hello';

    private const string ANSWER = 'local_fixtureone:hello';

    #[Test]
    public function theSameRouteAnswersByThePluginEntryAndByRphp(): void
    {
        $browser = $this->browserAs([]);
        $entry = $browser->get(self::ENTRY);
        self::assertSame(200, $entry->status, $entry->body);
        self::assertSame(self::ANSWER, $entry->body);

        $native = $browser->get(self::NATIVE);

        if (!RouterBridgeSupport::isAvailable()) {
            self::assertNotSame(self::ANSWER, $native->body, 'below Moodle 5.1 r.php must not reach the product');

            return;
        }

        self::assertSame(200, $native->status, $native->body);
        self::assertSame(self::ANSWER, $native->body);
    }

    #[Test]
    public function aBearerRequestIsInterceptedByMoodle(): void
    {
        $answer = $this->browserAs([])->get(self::NATIVE, ['Authorization' => 'Bearer integration-not-a-token']);

        self::assertNotSame(self::ANSWER, $answer->body);
        self::assertNotSame(200, $answer->status);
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
