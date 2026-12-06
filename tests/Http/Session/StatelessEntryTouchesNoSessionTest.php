<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use Closure;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionController;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;

/**
 * A web-service-token entry, a CLI run and a scheduled task open no session:
 * no session is attached, `$_SESSION` is not read or written, no flash is
 * built and no header of the session (cookie, cache rule of a used session)
 * is added. A forged session cookie on such an
 * entry changes none of it. The entry constants are process-wide, so each test
 * runs in its own process.
 *
 * @internal
 */
#[CoversClass(MoodleSessionStorage::class)]
#[CoversClass(MoodleFlashShareListener::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StatelessEntryTouchesNoSessionTest extends SessionEntryTestCase
{
    #[Test]
    public function aWebServiceTokenEntryOpensNoSession(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer token-1';

        $this->assertStateless($this->serveMain('/plain', []));
    }

    #[Test]
    public function aCliRunOpensNoSession(): void
    {
        \define('CLI_SCRIPT', true);

        $this->assertStateless($this->serveMain('/plain', []));
    }

    #[Test]
    public function aScheduledTaskBuildsNoSession(): void
    {
        $before = $_SESSION;
        $container = FixtureComposition::compile('local_producta');

        // A task runs its own services; the session is never asked for.
        $container->get('event_dispatcher');

        self::assertFalse($container->initialized(HttpKernelFactory::SESSION_ID));
        self::assertSame($before, $_SESSION);
    }

    #[Test]
    public function aForgedSessionCookieDoesNotStartOrThrow(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $before = $_SESSION;

        $response = $this->serveMain('/plain', ['PHPSESSID' => 'forged-by-the-client', 'MoodleSession' => 'forged']);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse(SessionController::$seen['hasSession']);
        self::assertFalse(SessionController::$seen['hasPreviousSession']);
        self::assertSame($before, $_SESSION);
        $this->assertStateless($response);
    }

    private function assertStateless(Response $response): void
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertFalse(SessionController::$seen['hasSession'], 'no session is attached');
        self::assertSame(['SESSION', 'USER'], array_keys($_SESSION), 'no bag reached $_SESSION');
        self::assertNotInstanceOf(Closure::class, InertiaManager::getShared()['flash'] ?? null, 'no flash merge is shared');
        self::assertArrayNotHasKey('_middag_local_producta_flashes', $_SESSION, 'no flash was built');

        // No header of the session: no session cookie, and the session the
        // product defines was never used.
        foreach ($response->headers->getCookies() as $cookie) {
            self::assertNotSame(session_name(), $cookie->getName());
        }

        if (ProductAKernel::container()->initialized(HttpKernelFactory::SESSION_ID)) {
            $session = ProductAKernel::get(HttpKernelFactory::SESSION_ID);
            self::assertInstanceOf(Session::class, $session);
            self::assertSame(0, $session->getUsageIndex());
        }
    }
}
