<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session\Fixture;

use Closure;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\SessionCacheControlListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * The actions the session tests serve through a product kernel. They are
 * public routes without the CSRF token step: the tests are about the
 * session, not about the login or the token.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class SessionController
{
    /** @var array<string, mixed> what the last action saw */
    public static array $seen = [];

    public function write(Request $request): Response
    {
        $request->getSession()->set('written', 'yes');

        return new Response('written', 200, ['Cache-Control' => 'public, max-age=3600']);
    }

    public function plain(Request $request): Response
    {
        self::$seen = ['hasSession' => $request->hasSession(), 'hasPreviousSession' => $request->hasPreviousSession()];

        return new Response('plain');
    }

    public function optOut(Request $request): Response
    {
        $request->getSession()->set('written', 'yes');

        return new Response('cacheable', 200, [
            'Cache-Control' => 'public, max-age=600',
            AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER => 'true',
        ]);
    }

    public function sesskey(Request $request): Response
    {
        // What the CSRF token share step leaves on a page that embeds the sesskey.
        $request->attributes->set(SessionCacheControlListener::CSRF_TOKEN_ATTRIBUTE, 'sesskey-7');

        return new Response('<meta name="csrf" content="sesskey-7">');
    }

    public function flash(Request $request): Response
    {
        $session = $request->getSession();

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('success', 'one');
            $session->getFlashBag()->add('success', 'two');
        }

        return new Response('flashed');
    }

    /** Resolves the `flash` prop, as an Inertia page does. */
    public function page(): JsonResponse
    {
        $flash = InertiaManager::getShared()['flash'] ?? null;
        $value = $flash instanceof Closure ? $flash() : $flash;

        return new JsonResponse(['flash' => $value]);
    }

    public function redirect(): RedirectResponse
    {
        return new RedirectResponse('/local/producta/index.php/page', 303);
    }

    public function error(): JsonResponse
    {
        return new JsonResponse(['error' => 'invalid'], 422);
    }
}
