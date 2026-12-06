<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

use Middag\Framework\Http\Inertia\XsrfCookieListener;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * Moodle's rules for the `XSRF-TOKEN` cookie that the framework's
 * {@see XsrfCookieListener} (-100) writes with the sesskey.
 *
 * It runs at -150, before the framework's `SessionCacheControlListener`
 * (-1000):
 *
 * - no cookie on a 5xx response, nor on a request without a sesskey;
 * - otherwise the cookie is written again with Moodle's session cookie path
 *   (`$CFG->sessioncookiepath`, checked against `wwwroot` as Moodle's session
 *   manager does), `SameSite=Lax`, not `HttpOnly`, and `Secure` exactly when
 *   the request is secure, which the kernel makes true for an https `wwwroot`
 *   or `$CFG->sslproxy`;
 * - on a route that shares the token, the opt-out header
 *   `Symfony-Session-NoAutoCacheControl` is removed, so the response leaves
 *   `private`.
 *
 * It never removes the request attribute `_middag_csrf_token`: that attribute
 * is what turns the response `private`.
 *
 * @internal
 */
final class MoodleXsrfCookieListener
{
    public const int PRIORITY = -150;

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $token = $request->attributes->get(CsrfTokenShareListener::REQUEST_ATTRIBUTE);
        $shares = \is_string($token) && $token !== '';

        if ($shares) {
            $response->headers->remove(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER);
        }

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() !== XsrfCookieListener::COOKIE) {
                continue;
            }

            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());

            if ($shares && !$response->isServerError() && MoodleSesskeyVerifier::sessionKey() !== '') {
                $response->headers->setCookie($this->cookie((string) $cookie->getValue(), $request));
            }
        }
    }

    /**
     * Moodle's session cookie path: `$CFG->sessioncookiepath` when it is `/`,
     * or a prefix of the `wwwroot` path that ends with `/`; the `wwwroot` path
     * otherwise.
     */
    public static function cookiePath(): string
    {
        $configured = $GLOBALS['CFG']->sessioncookiepath ?? '';
        $wwwroot = $GLOBALS['CFG']->wwwroot ?? '';
        $path = (\is_string($wwwroot) ? (string) parse_url($wwwroot, PHP_URL_PATH) : '') . '/';

        if ($configured === '/') {
            return '/';
        }

        if (!\is_string($configured) || $configured === '' || !str_starts_with($path, $configured) || !str_ends_with($configured, '/')) {
            return $path;
        }

        return $configured;
    }

    private function cookie(string $value, Request $request): Cookie
    {
        return Cookie::create(XsrfCookieListener::COOKIE, $value, 0, self::cookiePath(), null, $request->isSecure(), false, false, Cookie::SAMESITE_LAX);
    }
}
