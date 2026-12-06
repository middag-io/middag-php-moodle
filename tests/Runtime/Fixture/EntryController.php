<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Closure;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Framework\Http\Session\SessionCacheControlListener;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The actions the entry tests reach through the kernel.
 *
 * The entry tests prove emission and request handling, not access: the
 * fixture is public and opts out of the CSRF check in its own body.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class EntryController
{
    /** @var list<string> what the actions saw, in order */
    public static array $seen = [];

    /** A callback an action runs, for nested handling and failures. */
    public static ?Closure $inside = null;

    public function hello(): Response
    {
        return new Response('hello');
    }

    public function echo(Request $request): JsonResponse
    {
        return new JsonResponse([
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'base' => $request->getBaseUrl(),
            'scheme' => $request->getScheme(),
            'host' => $request->getHost(),
            'port' => $request->getPort(),
            'origin' => $request->getSchemeAndHttpHost(),
            'secure' => $request->isSecure(),
            'query' => $request->query->all(),
            'form' => $request->request->all(),
            'session' => $request->hasSession(),
            'attributes' => array_keys($request->attributes->all()),
            'client' => $request->getClientIp(),
        ]);
    }

    public function nested(Request $request): Response
    {
        $callback = self::$inside;

        return $callback instanceof Closure ? $callback($request) : new Response('no callback');
    }

    public function stream(): StreamedResponse
    {
        return new StreamedResponse(static function (): void {
            foreach (['alpha', 'beta', 'gamma'] as $chunk) {
                echo $chunk;
            }
        });
    }

    public function file(): BinaryFileResponse
    {
        return new BinaryFileResponse(__FILE__);
    }

    public function redirect(): RedirectResponse
    {
        return new RedirectResponse('https://elsewhere.example/target', 302);
    }

    public function fail(): never
    {
        throw new RuntimeException('secret-detail-9c1d: the action failed');
    }

    public function usesSession(Request $request): Response
    {
        $request->getSession()->set('touched', true);

        return new Response('session');
    }

    public function takesToken(Request $request): Response
    {
        $request->attributes->set(SessionCacheControlListener::CSRF_TOKEN_ATTRIBUTE, true);

        return new Response('token');
    }

    public function inertia(Request $request): InertiaResponse
    {
        self::$seen[] = 'inertia';

        return new InertiaResponse('Page', ['from' => 'action'], $request);
    }

    public function missing(): Response
    {
        return new Response('missing', 404);
    }
}
