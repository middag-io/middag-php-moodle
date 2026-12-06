<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\EventListener;

use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A refusal of `MoodleAuthenticator::check()` reaches the framework's route
 * access listener, which redirects to the authenticator's `loginPath()`.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
#[RunTestsInSeparateProcesses]
final class RouteAccessListenerMoodleTest extends AccessTestCase
{
    #[Test]
    public function aDenialRedirectsToTheLoginPath(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        $response = $this->serve('/page/secured', headers: ['Accept' => 'text/html']);

        self::assertTrue($response->isRedirect());
        self::assertSame((new MoodleAuthenticator(new RequestStack()))->loginPath(), $response->headers->get('Location'));
        self::assertGreaterThanOrEqual(1, $GLOBALS['__middag_test_require_login_calls'] ?? 0, 'The denial came from require_login().');
    }

    #[Test]
    public function aGuestIsDeniedAndRedirected(): void
    {
        $GLOBALS['__middag_test_isguest'] = true;
        $GLOBALS['USER'] = (object) ['id' => 1, 'username' => 'guest'];

        $response = $this->serve('/page/secured', headers: ['Accept' => 'text/html']);

        self::assertTrue($response->isRedirect());
        self::assertSame((new MoodleAuthenticator(new RequestStack()))->loginPath(), $response->headers->get('Location'));
    }
}
