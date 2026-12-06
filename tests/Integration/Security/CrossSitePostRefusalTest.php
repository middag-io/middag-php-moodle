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

use Middag\Moodle\Tests\Integration\Fixture\FixturePageController;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * A cross-site POST to a state-changing route of a product, carrying the
 * logged-in session cookie and an arbitrary bearer header, is refused without
 * a side effect when the sesskey is missing or wrong: the bearer header never
 * stands in for the session's CSRF token. The same POST with the valid
 * sesskey from the site's own origin succeeds. Both by the plugin entry and,
 * where Moodle's router serves it, by r.php.
 *
 * @internal
 */
#[CoversNothing]
final class CrossSitePostRefusalTest extends MoodleSiteTestCase
{
    private const string COMPONENT = 'local_fixtureone';

    private const string ENTRY = '/local/fixtureone/index.php/counter';

    private const string NATIVE = '/r.php/api/rest/v2/local_fixtureone/counter';

    protected function tearDown(): void
    {
        unset_config(FixturePageController::COUNTER_KEY, self::COMPONENT);
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('forgedRequests')]
    public function aCrossSitePostWithABearerHeaderAndNoValidSesskeyIsRefused(string $path, ?string $sesskey): void
    {
        $browser = $this->browserAs([]);
        $fields = $sesskey === null ? ['value' => '1'] : ['value' => '1', 'sesskey' => $sesskey];

        $answer = $browser->post($path, $fields, [
            'Origin' => 'https://attacker.example',
            'Referer' => 'https://attacker.example/form.html',
            'Authorization' => 'Bearer ' . bin2hex(random_bytes(16)),
        ]);

        self::assertNotSame(200, $answer->status, $answer->body);
        self::assertNotSame('incremented', $answer->body);
        self::assertSame(0, FixturePageController::counter(self::COMPONENT), 'the refused request changed state');

        if ($path === self::ENTRY || (int) $GLOBALS['CFG']->branch < 503) {
            // A 403 on both paths, from different refusers: on the plugin
            // entry it is the framework's CSRF check; on r.php below 5.3
            // (4.5.17 here) it comes from Moodle's own router middleware,
            // before the request reaches the library.
            self::assertSame(403, $answer->status, $answer->body);
        }
    }

    /**
     * @return iterable<string, array{string, null|string}>
     */
    public static function forgedRequests(): iterable
    {
        foreach (['entry' => self::ENTRY, 'r.php' => self::NATIVE] as $via => $path) {
            yield $via . ', no sesskey' => [$path, null];

            yield $via . ', wrong sesskey' => [$path, 'notthesesskey'];
        }
    }

    #[Test]
    public function theSamePostWithTheValidSesskeyFromTheSiteSucceeds(): void
    {
        global $CFG;

        $browser = $this->browserAs([]);
        $sesskey = $this->sesskeyOf($browser);

        $answer = $browser->post(self::ENTRY, ['value' => '1', 'sesskey' => $sesskey], [
            'Origin' => rtrim((string) $CFG->wwwroot, '/'),
            'Referer' => $CFG->wwwroot . '/local/fixtureone/index.php',
        ]);

        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame('incremented', $answer->body);
        self::assertSame(1, FixturePageController::counter(self::COMPONENT));
    }

    private function sesskeyOf(SiteBrowser $browser): string
    {
        $sesskey = $browser->get('/local/fixtureone/index.php/session/read')->json()['sesskey'] ?? null;
        self::assertIsString($sesskey);

        return $sesskey;
    }
}
