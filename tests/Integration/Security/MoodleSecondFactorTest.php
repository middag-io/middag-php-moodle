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
 * Moodle's second factor (`tool_mfa`) with the email factor enabled and not
 * passed: a framework route is refused and sent to the factor's page, even
 * where the site excluded the route's URL from the factor and Moodle's own
 * pages let the same session through.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleSecondFactorTest extends MoodleSiteTestCase
{
    private const string PAGE = '/local/fixtureone/index.php';

    private const string FACTOR_PAGE = '/admin/tool/mfa/auth.php';

    protected function setUp(): void
    {
        parent::setUp();

        if (!is_dir($GLOBALS['CFG']->dirroot . '/admin/tool/mfa/factor/email')) {
            self::fail('This Moodle has no tool_mfa email factor.');
        }

        set_config('enabled', 1, 'tool_mfa');
        set_config('enabled', 1, 'factor_email');
        set_config('weight', 100, 'factor_email');
        // Moodle itself does not ask the factor on these URLs.
        set_config('redir_exclusions', implode("\n", [self::PAGE, '/user/profile.php']), 'tool_mfa');
    }

    protected function tearDown(): void
    {
        set_config('redir_exclusions', '', 'tool_mfa');
        set_config('enabled', 0, 'factor_email');
        set_config('enabled', 0, 'tool_mfa');

        parent::tearDown();
    }

    #[Test]
    public function aPendingSecondFactorIsNotAuthenticated(): void
    {
        $this->assertSentToTheFactor($this->pendingBrowser()->get(self::PAGE));
    }

    #[Test]
    public function requireLoginAloneWouldPass(): void
    {
        $browser = $this->pendingBrowser();

        // A Moodle page that only calls require_login() opens for this session.
        $profile = $browser->get('/user/profile.php');
        self::assertSame(200, $profile->status, (string) $profile->header('location'));

        $this->assertSentToTheFactor($browser->get(self::PAGE));
    }

    #[Test]
    public function anExcludedUrlIsNotExcludedForAFrameworkRoute(): void
    {
        $browser = $this->pendingBrowser();

        // Off the exclusions, Moodle's own hook asks for the factor first.
        set_config('redir_exclusions', '/user/profile.php', 'tool_mfa');
        $this->assertSentToTheFactor($browser->get(self::PAGE));

        // On them, the route still is refused, by the library.
        set_config('redir_exclusions', implode("\n", [self::PAGE, '/user/profile.php']), 'tool_mfa');
        $this->assertSentToTheFactor($browser->get(self::PAGE));
    }

    /**
     * A user with the route's capability, past the password and not past the factor.
     */
    private function pendingBrowser(): SiteBrowser
    {
        $user = $this->userWith(['local/fixtureone:view']);

        return $this->browserLoggedInAs($user);
    }

    private function assertSentToTheFactor(HttpAnswer $answer): void
    {
        self::assertContains($answer->status, [302, 303], $answer->status . ' ' . substr($answer->body, 0, 600));
        self::assertStringContainsString(self::FACTOR_PAGE, (string) $answer->header('location'));
        self::assertStringNotContainsString('local_fixtureone', $answer->body);
    }
}
