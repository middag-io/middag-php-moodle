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
 * A protected route of a product over HTTP: without a login it does not run
 * and sends the browser to Moodle's login page; without the capability it is
 * a 403; with it, the page answers.
 *
 * @internal
 */
#[CoversNothing]
final class AccessOverHttpTest extends MoodleSiteTestCase
{
    private const string PAGE = '/local/fixtureone/index.php';

    #[Test]
    public function aProtectedRouteWithoutALoginDoesNotRun(): void
    {
        $answer = SiteBrowser::forSite()->get(self::PAGE);

        self::assertContains($answer->status, [302, 303], $answer->body);
        self::assertStringContainsString('/login/index.php', (string) $answer->header('location'));
        self::assertStringNotContainsString('local_fixtureone', $answer->body);
    }

    #[Test]
    public function aMissingCapabilityIsA403(): void
    {
        $answer = $this->browserAs([])->get(self::PAGE);

        self::assertSame(403, $answer->status);
        self::assertStringNotContainsString('local_fixtureone', $answer->body);
    }

    #[Test]
    public function theCapabilityOpensThePage(): void
    {
        $answer = $this->browserAs(['local/fixtureone:view'])->get(self::PAGE);

        self::assertSame(200, $answer->status, $answer->body);
        self::assertSame('local_fixtureone', $answer->body);
    }
}
