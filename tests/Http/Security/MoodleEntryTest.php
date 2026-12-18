<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use Middag\Moodle\Http\Security\MoodleEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The cookie state of Moodle 5.3's session manager, without the
 * `NO_MOODLE_COOKIES` constant (which a test cannot undefine): a native route
 * declared with `cookies: false` is cookieless unless a session already runs.
 *
 * @internal
 */
#[CoversClass(MoodleEntry::class)]
final class MoodleEntryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (\defined('NO_MOODLE_COOKIES') || \defined('WS_SERVER')) {
            self::markTestSkipped('The process defines an entry constant.');
        }
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cookies_supported'], $GLOBALS['__middag_test_session_active']);

        parent::tearDown();
    }

    #[Test]
    public function aRouteThatTakesCookiesIsASessionEntry(): void
    {
        $GLOBALS['__middag_test_cookies_supported'] = true;

        self::assertFalse(MoodleEntry::isCookieless());
        self::assertTrue(MoodleEntry::hasSession());
    }

    #[Test]
    public function aRouteWithoutCookiesAndNoSessionIsCookieless(): void
    {
        $GLOBALS['__middag_test_cookies_supported'] = false;
        $GLOBALS['__middag_test_session_active'] = false;

        self::assertTrue(MoodleEntry::isCookieless());
        self::assertFalse(MoodleEntry::hasSession());
    }

    #[Test]
    public function aRunningSessionIsNeverCookieless(): void
    {
        $GLOBALS['__middag_test_cookies_supported'] = false;
        $GLOBALS['__middag_test_session_active'] = true;

        self::assertFalse(MoodleEntry::isCookieless());
    }

    #[Test]
    public function noEntryConstantIsAWebServiceServer(): void
    {
        self::assertFalse(MoodleEntry::isWebServiceServer());
    }
}
