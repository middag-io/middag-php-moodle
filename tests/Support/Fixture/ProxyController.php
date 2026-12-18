<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support\Fixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Moodle\Support\RouterBridgeSupport;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The actions the native router bridge tests reach through a plugin's kernel.
 *
 * The bridge tests prove the request shape, not access: the fixture is
 * public and opts out of the CSRF check in its own body.
 *
 * @internal
 */
#[Auth(login: false)]
#[Csrf(disabled: true)]
final class ProxyController
{
    /** The file the `file` action serves. */
    public static string $file = '';

    public function echo(Request $request): JsonResponse
    {
        $files = [];
        $fileContents = [];

        foreach ($request->files->all() as $name => $file) {
            $files[$name] = $file->getClientOriginalName();
            $fileContents[$name] = (string) file_get_contents($file->getPathname());
        }

        return new JsonResponse([
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'base' => $request->getBaseUrl(),
            'query' => $request->query->all(),
            'query_string' => $request->server->get('QUERY_STRING'),
            'form' => $request->request->all(),
            'content' => $request->getContent(),
            'json' => json_decode($request->getContent() ?: 'null', true),
            'headers' => $request->headers->all(),
            'cookies' => $request->cookies->all(),
            'attribute' => $request->attributes->get('route_name'),
            'attributes' => array_keys($request->attributes->all()),
            'native_router' => $request->attributes->get(RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE),
            'client_ip' => $request->getClientIp(),
            'origin' => $request->getSchemeAndHttpHost(),
            'host' => $request->getHost(),
            'secure' => $request->isSecure(),
            'script_name' => $request->server->get('SCRIPT_NAME'),
            'script_filename' => $request->server->get('SCRIPT_FILENAME'),
            'php_self' => $request->server->get('PHP_SELF'),
            'files' => $files,
            'file_contents' => $fileContents,
            'file_class' => array_map(static fn (object $file): string => $file::class, $request->files->all()),
        ]);
    }

    public function item(Request $request): Response
    {
        return new Response((string) $request->attributes->get('id'));
    }

    public function onlyPost(): Response
    {
        return new Response('post-only');
    }

    public function status(Request $request): Response
    {
        return new Response('', (int) $request->attributes->get('code'));
    }

    public function multi(): Response
    {
        $response = new Response('multi');
        $response->headers->set('X-Multi', ['one', 'two', 'three']);
        $response->headers->setCookie(Cookie::create('a', '1'));
        $response->headers->setCookie(Cookie::create('b', '2'));

        return $response;
    }

    public function bytes(): Response
    {
        return new Response("\x00\x01\xFF\xFEbinary\r\n\x00tail", 200, ['Content-Type' => 'application/octet-stream']);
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
        return new BinaryFileResponse(self::$file);
    }

    public function fail(): never
    {
        throw new RuntimeException('leak-marker-7f3a: controller failed');
    }
}
