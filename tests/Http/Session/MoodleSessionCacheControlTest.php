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

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * A Moodle response that used the session, or that embeds the sesskey token,
 * leaves private, must-revalidate, max-age=0, also when it asked for more; the
 * opt-out header is honoured and never leaves.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MoodleSessionCacheControlTest extends SessionEntryTestCase
{
    #[Test]
    public function aResponseThatUsedTheSessionIsPrivate(): void
    {
        $response = $this->serveMain('/write');

        $this->assertPrivate($response);
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertTrue($response->headers->has('Expires'));
        self::assertSame('yes', $_SESSION['_middag_local_producta_attributes']['written']);
    }

    #[Test]
    public function theOptOutHeaderIsHonouredAndRemoved(): void
    {
        $response = $this->serveMain('/opt-out');

        self::assertFalse($response->headers->has(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('600', $response->headers->getCacheControlDirective('max-age'));
    }

    #[Test]
    public function aSesskeyResponseIsPrivate(): void
    {
        // A first visit: no session cookie yet, so nothing reads the session.
        $response = $this->serveMain('/sesskey', []);

        $this->assertPrivate($response);

        $session = ProductAKernel::get(HttpKernelFactory::SESSION_ID);
        self::assertInstanceOf(Session::class, $session);
        self::assertSame(0, $session->getUsageIndex(), 'no Session was used');
    }

    private function assertPrivate(Response $response): void
    {
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('must-revalidate'));
        self::assertSame('0', $response->headers->getCacheControlDirective('max-age'));
    }
}
