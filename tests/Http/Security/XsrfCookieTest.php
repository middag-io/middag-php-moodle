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

use Middag\Framework\Http\Inertia\XsrfCookieListener;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Middag\Moodle\Http\Security\MoodleXsrfCookieListener;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * The `XSRF-TOKEN` cookie carries the sesskey with Moodle's flags, and a
 * response that shares the token leaves `private`.
 *
 * @internal
 */
#[CoversClass(MoodleXsrfCookieListener::class)]
#[RunTestsInSeparateProcesses]
final class XsrfCookieTest extends AccessTestCase
{
    #[Test]
    public function secureFollowsWwwrootAndSslproxy(): void
    {
        $GLOBALS['CFG']->wwwroot = 'https://moodle.example';
        self::assertTrue($this->cookie($this->serveFresh('/page/secured'))->isSecure(), 'https wwwroot');

        $GLOBALS['CFG']->wwwroot = 'http://moodle.example';
        $GLOBALS['__middag_test_is_https'] = false;
        self::assertFalse($this->cookie($this->serveFresh('/page/secured', headers: ['X-Forwarded-Proto' => 'https', 'HTTPS' => 'on']))->isSecure(), 'http wwwroot, forwarded headers ignored');

        $GLOBALS['CFG']->sslproxy = 1;
        self::assertTrue($this->cookie($this->serveFresh('/page/secured'))->isSecure(), 'sslproxy');
        unset($GLOBALS['CFG']->sslproxy, $GLOBALS['__middag_test_is_https']);
    }

    #[Test]
    public function pathSameSiteAndHttpOnly(): void
    {
        $GLOBALS['CFG']->wwwroot = 'https://moodle.example/campus';
        $cookie = $this->cookie($this->serveFresh('/page/secured'));

        self::assertSame(self::SESSKEY, $cookie->getValue());
        self::assertSame('/campus/', $cookie->getPath());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertFalse($cookie->isHttpOnly());

        $GLOBALS['CFG']->sessioncookiepath = '/';
        self::assertSame('/', $this->cookie($this->serveFresh('/page/secured'))->getPath());

        // A configured path that is not a prefix of wwwroot is replaced, as Moodle does.
        $GLOBALS['CFG']->sessioncookiepath = '/other/';
        self::assertSame('/campus/', $this->cookie($this->serveFresh('/page/secured'))->getPath());
    }

    #[Test]
    public function noCookieOnServerErrorOrWithoutSesskey(): void
    {
        $response = $this->serveFresh('/page/broken');
        self::assertSame(500, $response->getStatusCode());
        self::assertNull($this->cookieOrNull($response));

        $GLOBALS['__middag_test_sesskey'] = false;
        $response = $this->serveFresh('/page/secured');
        self::assertSame(200, $response->getStatusCode());
        self::assertNull($this->cookieOrNull($response));
    }

    #[Test]
    public function aPublicResponseThatSharesTheTokenLeavesPrivate(): void
    {
        $response = $this->serveFresh('/page/cached');
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('must-revalidate'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertNotNull($this->cookieOrNull($response));

        // #[Csrf(disabled: true)]: no token is shared, no cookie, the response stays public.
        $response = $this->serveFresh('/page/neutral');
        self::assertNull($this->cookieOrNull($response));
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame('600', $response->headers->getCacheControlDirective('s-maxage'));
    }

    #[Test]
    public function theOptOutHeaderIsRemovedOnATokenRouteAndTheResponseLeavesPrivate(): void
    {
        $response = $this->serveFresh('/page/opt-out-header');

        // The route marked itself public with s-maxage: the framework's
        // cache-control listener overrides it because the opt-out header is gone.
        self::assertFalse($response->headers->has(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER));
        $this->assertSessionPrivate($response);
        self::assertNotNull($this->cookieOrNull($response));
    }

    #[Test]
    public function aResponseWithTheTokenIsPrivate(): void
    {
        $response = $this->serveFresh('/page/secured');

        $this->assertSessionPrivate($response);
        self::assertSame(self::SESSKEY, $this->cookie($response)->getValue());
    }

    #[Test]
    public function theEchoedCookieSatisfiesTheGate(): void
    {
        $token = $this->cookie($this->serveFresh('/page/secured'))->getValue();

        // axios echoes the cookie in X-XSRF-TOKEN on the Inertia visit that follows.
        $response = $this->serveFresh('/page/mutate', 'POST', ['X-Inertia' => 'true', 'X-XSRF-TOKEN' => (string) $token]);

        self::assertSame(303, $response->getStatusCode());
    }

    private function cookieOrNull(Response $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === XsrfCookieListener::COOKIE) {
                return $cookie;
            }
        }

        return null;
    }

    private function cookie(Response $response): Cookie
    {
        return $this->cookieOrNull($response) ?? self::fail('No XSRF-TOKEN cookie: ' . CsrfTokenShareListener::REQUEST_ATTRIBUTE);
    }

    /**
     * What only the framework's session cache-control listener sets: Symfony's
     * default `no-cache, private` does not satisfy it.
     */
    private function assertSessionPrivate(Response $response): void
    {
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('must-revalidate'));
        self::assertSame(0, $response->getMaxAge());
        self::assertTrue($response->headers->has('Expires'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
    }
}
