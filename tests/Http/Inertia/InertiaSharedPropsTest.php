<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Inertia\XsrfCookieListener;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The CSRF token reaches the client as the framework's shared prop.
 *
 * @internal
 */
#[CoversClass(MoodleSesskeyVerifier::class)]
#[RunTestsInSeparateProcesses]
final class InertiaSharedPropsTest extends AccessTestCase
{
    #[Test]
    public function theCsrfPropIsCsrfToken(): void
    {
        $response = $this->serveFresh('/page/secured', headers: ['X-Inertia' => 'true']);
        $shared = InertiaManager::getShared();

        self::assertArrayHasKey('csrfToken', $shared);
        self::assertArrayNotHasKey('csrf_token', $shared);
        self::assertSame(self::SESSKEY, $shared['csrfToken']);

        $cookies = array_values(array_filter($response->headers->getCookies(), static fn (Cookie $cookie): bool => $cookie->getName() === XsrfCookieListener::COOKIE));
        self::assertCount(1, $cookies);
        self::assertSame($shared['csrfToken'], $cookies[0]->getValue());
    }
}
