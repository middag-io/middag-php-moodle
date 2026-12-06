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

use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessLog;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * `$CFG->forcelogin` on a route published with `#[Auth(login: false)]`: a page
 * asks for the login as Moodle's `require_course_login()` does, an API stays
 * open as Moodle's `loginrequired => false` services do behind
 * `lib/ajax/service-nologin.php`.
 *
 * @internal
 */
#[CoversClass(MoodleLoginPolicy::class)]
#[RunTestsInSeparateProcesses]
final class PublicRouteForceloginTest extends AccessTestCase
{
    #[Test]
    public function aPublicPageAsksForLoginWhenForceloginIsOn(): void
    {
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        $response = $this->serve('/page/open', headers: ['Accept' => 'text/html']);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('https://moodle.test/login/index.php', $response->headers->get('Location'));
        self::assertSame('https://moodle.example/local/producta/index.php/page/open', $GLOBALS['SESSION']->wantsurl ?? null);
        self::assertNotContains('action', AccessLog::$events);

        // A logged-in user reaches it.
        unset($GLOBALS['__middag_test_require_login_refuses']);
        self::assertSame('open', $this->serve('/page/open')->getContent());
    }

    #[Test]
    public function theGuestIsRefusedOnAPublicPageWhenForceloginIsOn(): void
    {
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_isguest'] = true;
        $GLOBALS['USER'] = (object) ['id' => 1, 'username' => 'guest'];

        $response = $this->serve('/page/open', headers: ['Accept' => 'text/html']);

        self::assertSame(303, $response->getStatusCode());
        self::assertNotContains('action', AccessLog::$events);
    }

    #[Test]
    public function aPublicApiStaysOpenWhenForceloginIsOn(): void
    {
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        $response = $this->serve('/api/hook');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('hook', self::json($response)['action'] ?? null);
        self::assertArrayNotHasKey('__middag_test_require_login_calls', $GLOBALS);
    }

    #[Test]
    public function aPublicPageStaysOpenWhenForceloginIsOff(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        self::assertSame('open', $this->serve('/page/open')->getContent());
        self::assertArrayNotHasKey('__middag_test_require_login_calls', $GLOBALS);
    }
}
