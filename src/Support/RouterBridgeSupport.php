<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use Closure;
use InvalidArgumentException;
use Middag\Framework\Exception\ErrorCode;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Runtime\MoodleHostContext;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionMethod;
use Slim\Routing\RouteContext;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\FileBag;
use Throwable;

/**
 * The bridge between Moodle's native router and the plugin kernels.
 *
 * Moodle's router discovers a plugin's `route\api` classes from 4.5 on, so a
 * native route that calls {@see self::proxyRequest()} is live on the whole
 * range; only {@see self::register()} and the OpenAPI listing are gated at 5.1.
 *
 * This bridge enables:
 * - MIDDAG endpoints accessible via r.php (friendly URLs), for reads
 * - MIDDAG OpenAPI spec visible in /admin/swaggerui.php
 *
 * Writes that ride the Moodle session go through the plugin entry
 * (`<plugin>/index.php`), not r.php: from Moodle 4.5.17 and 5.3.2 on, core
 * refuses a mutating request on r.php unless it carries the
 * `X-Moodle-Sesskey` header, before MIDDAG sees it.
 *
 * The bridge is the one place where Moodle's PSR-7 router meets the
 * HttpFoundation kernel. A native route delegates to the plugin's kernel:
 * the incoming PSR-7 request is shaped for the kernel, converted with
 * `HttpFoundationFactory`, handled by `handleRequest()` of the plugin's own
 * `Kernel` class, and the `Response` is converted back with `PsrHttpFactory`
 * and copied onto the response Moodle passed in. The same controllers, access
 * decision and middleware run whichever router the request came through.
 *
 * Moodle's router changes the request before the proxy sees it; the proxy
 * undoes what it can. It rebuilds the query params Moodle drops, re-parses a
 * form body Moodle empties and forwards the path still encoded (see
 * {@see self::proxyRequest()}).
 *
 * Limits on r.php that the proxy cannot lift:
 * - The native path does not stream: Moodle's router needs a PSR-7 response,
 *   and `PsrHttpFactory` collects a `StreamedResponse`, and a
 *   `BinaryFileResponse` with `Content-Range`, into memory. A route that must
 *   stream, send a ranged download or hold a connection open is served by the
 *   plugin entry (`Kernel::handle()` on the plugin's own class).
 * - A token authenticates on r.php only through a route declared with
 *   `cookies: false`: such a request has no Moodle session, and only tokens
 *   of the declared `acceptedTokenServices` are accepted, statelessly, as on
 *   the plugin endpoint. With a session the token is ignored, and a session
 *   write belongs on the plugin entry (see above). From Moodle 5.3, core's
 *   `moodle_api_authentication_middleware` reads `Authorization: Bearer` for
 *   Moodle's own API keys and OAuth2 before the route runs, so a client sends
 *   the token in the `X-Middag-Token` header
 *   ({@see MoodleAuthenticator::TOKEN_HEADER});
 *   the `wstoken` query parameter also works, but leaves the token in access
 *   logs.
 * - Moodle adds `Access-Control-Allow-Origin: *` itself, and the native route
 *   declares no OPTIONS method, so a CORS preflight never reaches MIDDAG and
 *   MIDDAG's CORS rules do not apply. Cross-origin clients that need them must
 *   call the plugin's own endpoint.
 *
 * Safety:
 * - Uses VersionSupport::supports() + VersionSupport::symbolExists() to avoid
 *   fatal errors on Moodle < 5.1
 * - References Moodle 5.1 classes via strings, never via use statements
 *
 * Public API: consumers call it from their route proxy classes, directly or
 * through {@see Moodle::routerBridge()}.
 *
 * @api
 */
final class RouterBridgeSupport
{
    /**
     * The request attribute that tells the kernel the request came in through
     * Moodle's native router (`r.php`).
     *
     * The bridge empties the entry-script server parameters and drops the
     * attributes whose names start with an underscore, so the converted
     * request no longer says which script served it. The bridge sets this
     * attribute to `true` on the request it hands the kernel, after the
     * request is converted, so a host can recognise `r.php` as the door of
     * origin. No HTTP client can set it: query, body, cookies and headers
     * never become attributes, and an attribute of the same name on the
     * incoming PSR-7 request is dropped with the other reserved names.
     *
     * It is not proof of origin. Code in the same process can set it on a
     * request it builds, and a request the kernel derives from this one (the
     * error sub-request, for one) does not carry it. A host uses it only to
     * apply stricter rules, and fails closed when the running script is
     * `r.php` and the mark is missing.
     */
    public const string NATIVE_ROUTER_ATTRIBUTE = '_middag_native_router';

    /**
     * Feature matrix for VersionSupport::supports().
     */
    private const array FEATURE_MATRIX = [
        'moodle_router' => ['since' => '5.1'],
    ];

    /**
     * Path prefix of MIDDAG API routes in the framework router.
     */
    private const string API_PREFIX = '/api/';

    private const string MEDIA_TYPE_URLENCODED = 'application/x-www-form-urlencoded';

    private const string MEDIA_TYPE_MULTIPART = 'multipart/form-data';

    /**
     * Check if the Moodle native router is available.
     */
    public static function isAvailable(): bool
    {
        return VersionSupport::supports('moodle_router', self::FEATURE_MATRIX)
            && VersionSupport::symbolExists('core\router\route_loader_interface');
    }

    /**
     * Register MIDDAG routes in the Moodle native router.
     *
     * Called conditionally during plugin boot. Does nothing on Moodle < 5.1.
     *
     * Moodle auto-discovers routes from the consumer plugin's `route\api\*` and
     * `route\controller\*` namespaces. Proxy classes in those namespaces delegate
     * to proxyRequest() which forwards to the framework's HTTP kernel.
     */
    public static function register(): void
    {
        if (!self::isAvailable()) {
            return;
        }

        // Moodle 5.1+ route discovery is automatic via namespace convention.
        // Proxy classes in classes/route/api/ carry `route` attributes
        // and delegate to proxyRequest().
        // No programmatic registration needed — Moodle's route_loader
        // scans the namespace at boot time.
    }

    /**
     * Proxy a PSR-7 request from Moodle's native router to the plugin's kernel.
     *
     * The incoming request is forwarded whole: method, query string, headers,
     * cookies, parsed and raw body, uploaded files, attributes, protocol version
     * and server params. The URI path changes to `/api/<path>`, so the framework
     * router matches the MIDDAG API route. The entry-script server params change
     * with it: SCRIPT_NAME and SCRIPT_FILENAME are emptied, PHP_SELF is set to
     * the forwarded path and ORIG_SCRIPT_NAME is removed, so the framework
     * derives no base path from `r.php` and matches the forwarded path as is.
     * An attribute whose name starts with an underscore is reserved by the
     * kernel and is not forwarded: no PSR-7 attribute marks the converted request
     * as a web-service-token request or steers the router, only the plugin's
     * authenticator decides. The converted request carries
     * {@see self::NATIVE_ROUTER_ATTRIBUTE}, set by the bridge, so the host can
     * tell that `r.php` was the door of origin.
     *
     * The converted request gets the scheme, host and port of `$CFG->wwwroot`,
     * whatever the `Host` header says. The kernel's response is converted with
     * `PsrHttpFactory` and copied onto `$response`: status code and reason
     * phrase, every value of every header (a header the kernel sets replaces the
     * host's header of the same name; other host headers are kept) and the body
     * stream. A failure of the bridge itself yields the framework's error
     * envelope with status 500 and no detail; the detail goes to the error log.
     *
     * @param class-string<Kernel> $kernel   the plugin's own `Kernel` class
     * @param object               $request  the PSR-7 ServerRequestInterface Moodle's router passes to the route
     * @param object               $response the PSR-7 ResponseInterface Moodle's router passes to the route
     * @param string               $path     the MIDDAG API path to forward to, relative to `/api/`
     *
     * @throws InvalidArgumentException when $kernel is not a plugin kernel, or $request or $response is not the PSR-7 type above
     */
    public static function proxyRequest(string $kernel, object $request, object $response, string $path = ''): ResponseInterface
    {
        if (!is_subclass_of($kernel, Kernel::class)) {
            throw new InvalidArgumentException(sprintf('RouterBridgeSupport::proxyRequest() expects $kernel to be the Kernel class of a plugin, which extends %s, %s given.', Kernel::class, $kernel));
        }

        if (!$request instanceof ServerRequestInterface) {
            throw new InvalidArgumentException(sprintf('RouterBridgeSupport::proxyRequest() expects $request to implement %s, %s given.', ServerRequestInterface::class, $request::class));
        }

        if (!$response instanceof ResponseInterface) {
            throw new InvalidArgumentException(sprintf('RouterBridgeSupport::proxyRequest() expects $response to implement %s, %s given.', ResponseInterface::class, $response::class));
        }

        try {
            $converted = (new HttpFoundationFactory())->createRequest(self::forwardedRequest($request, $path));
            RequestOrigin::apply($converted);
            $converted->attributes->set(self::NATIVE_ROUTER_ATTRIBUTE, true);

            $kernel::claimNativeRoute(self::dispatchedComponent($request));

            $psr17 = new Psr17Factory();
            $psrResponse = (new PsrHttpFactory($psr17, $psr17, $psr17, $psr17))->createResponse($kernel::handleRequest($converted));

            return self::copyResponse($psrResponse, $response);
        } catch (Throwable $throwable) {
            $kernel::errorLogger()->error('The native router bridge failed: {message}', [
                'message' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);

            return self::errorResponse($response);
        }
    }

    /**
     * Get the URL to MIDDAG's OpenAPI spec (JSON format).
     *
     * Can be used to configure Swagger UI or external documentation tools.
     *
     * @param string $component the plugin component, such as `local_example`
     */
    public static function getOpenapiJsonUrl(string $component): string
    {
        global $CFG;

        return $CFG->wwwroot . '/' . MoodleHostContext::slashed($component) . '/index.php/api/openapi.json';
    }

    /**
     * Get the URL to MIDDAG's OpenAPI spec (YAML format).
     *
     * @param string $component the plugin component, such as `local_example`
     */
    public static function getOpenapiYamlUrl(string $component): string
    {
        global $CFG;

        return $CFG->wwwroot . '/' . MoodleHostContext::slashed($component) . '/index.php/api/openapi.yaml';
    }

    /**
     * Build the request the kernel sees: the incoming one at `/api/<path>`.
     */
    private static function forwardedRequest(ServerRequestInterface $request, string $path): ServerRequestInterface
    {
        $uri = $request->getUri()->withPath(self::API_PREFIX . self::rawPathTail($request, $path));

        $serverParams = array_replace($request->getServerParams(), [
            'SCRIPT_NAME' => '',
            'SCRIPT_FILENAME' => '',
            'PHP_SELF' => $uri->getPath(),
        ]);
        unset($serverParams['ORIG_SCRIPT_NAME']);

        $forwarded = (new Psr17Factory())
            ->createServerRequest($request->getMethod(), $uri, $serverParams)
            ->withProtocolVersion($request->getProtocolVersion())
            ->withCookieParams($request->getCookieParams())
            ->withQueryParams(self::queryParams($request))
            ->withParsedBody($request->getParsedBody())
            ->withUploadedFiles($request->getUploadedFiles())
            ->withBody($request->getBody());

        foreach ($request->getHeaders() as $name => $values) {
            $forwarded = $forwarded->withHeader((string) $name, $values);
        }

        foreach ($request->getAttributes() as $name => $value) {
            // Names that start with an underscore belong to the kernel.
            if (!str_starts_with((string) $name, '_')) {
                $forwarded = $forwarded->withAttribute((string) $name, $value);
            }
        }

        return self::withRecoveredFormBody($forwarded);
    }

    /**
     * Restore a form body Moodle's request validator emptied.
     *
     * The validator sets the parsed body to [] when the native route declares
     * no body. A url-encoded form (any method, PUT and PATCH included) is then
     * parsed again from the raw stream. A multipart POST has no raw stream to
     * parse (PHP consumed it), so it falls back to $_POST and $_FILES, and only
     * when they hold data. A non-empty parsed body is never replaced.
     */
    private static function withRecoveredFormBody(ServerRequestInterface $request): ServerRequestInterface
    {
        $parsedBody = $request->getParsedBody();

        if ($parsedBody !== null && $parsedBody !== []) {
            return $request;
        }

        $mediaType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));

        if ($mediaType === self::MEDIA_TYPE_URLENCODED) {
            $body = $request->getBody();

            if ($body->isSeekable()) {
                $body->rewind();
            }

            $raw = $body->getContents();
            parse_str($raw, $form);

            return $request
                ->withParsedBody($form)
                ->withBody((new Psr17Factory())->createStream($raw));
        }

        if ($mediaType === self::MEDIA_TYPE_MULTIPART && $request->getMethod() === 'POST') {
            if ($_POST !== []) {
                $request = $request->withParsedBody($_POST);
            }

            if ($request->getUploadedFiles() === [] && $_FILES !== []) {
                $request = $request->withUploadedFiles(self::uploadedFilesFromGlobals());
            }
        }

        return $request;
    }

    /**
     * PSR-7 uploaded files built from $_FILES (nested field names included).
     *
     * @return array<array-key, mixed>
     */
    private static function uploadedFilesFromGlobals(): array
    {
        return self::toPsrUploadedFiles((new FileBag($_FILES))->all(), new Psr17Factory());
    }

    /**
     * @param array<array-key, mixed> $files
     *
     * @return array<array-key, mixed>
     */
    private static function toPsrUploadedFiles(array $files, Psr17Factory $factory): array
    {
        $converted = [];

        foreach ($files as $key => $file) {
            if (\is_array($file)) {
                $converted[$key] = self::toPsrUploadedFiles($file, $factory);

                continue;
            }

            if (!$file instanceof UploadedFile) {
                continue;
            }

            $path = $file->getPathname();
            $stream = $file->getError() === UPLOAD_ERR_OK && is_file($path)
                ? $factory->createStreamFromFile($path)
                : $factory->createStream();

            $converted[$key] = $factory->createUploadedFile(
                $stream,
                $file->getSize() ?: null,
                $file->getError(),
                $file->getClientOriginalName(),
                $file->getClientMimeType(),
            );
        }

        return $converted;
    }

    /**
     * The still-encoded form of $path, as the client sent it.
     *
     * Moodle's Slim decodes the URI path before handing $path to the route
     * (twice on Moodle 5.3: once while resolving the route, once for the route
     * arguments), and the framework router decodes again when it matches.
     * Forwarding the decoded $path would decode it once too often (`%2541`
     * would become `A`, not `%41`). So the matching raw tail of the request URI
     * path is used: the shortest run of trailing segments that decodes, once or
     * twice, to $path. When the URI does not end with $path, each segment of
     * $path is encoded again instead.
     */
    private static function rawPathTail(ServerRequestInterface $request, string $path): string
    {
        $decoded = ltrim($path, '/');

        if ($decoded === '') {
            return '';
        }

        $segments = explode('/', $request->getUri()->getPath());

        for ($start = \count($segments) - 1; $start >= 0; --$start) {
            $tail = implode('/', \array_slice($segments, $start));

            if (rawurldecode($tail) === $decoded || rawurldecode(rawurldecode($tail)) === $decoded) {
                return $tail;
            }
        }

        return implode('/', array_map(rawurlencode(...), explode('/', $decoded)));
    }

    /**
     * Query params parsed from the raw URI query string.
     *
     * Moodle's request validator removes every query param the native route
     * does not declare, so getQueryParams() arrives empty for a proxy route.
     * The URI keeps the full query string, so the params are rebuilt from it,
     * the same way PHP fills $_GET.
     *
     * @return array<array-key, mixed>
     */
    private static function queryParams(ServerRequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);

        return $query;
    }

    /**
     * Copy status, reason phrase, every header value and the body stream.
     */
    private static function copyResponse(ResponseInterface $from, ResponseInterface $to): ResponseInterface
    {
        foreach ($from->getHeaders() as $name => $values) {
            $to = $to->withHeader((string) $name, $values);
        }

        $body = $from->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        return $to
            ->withBody($body)
            ->withStatus($from->getStatusCode(), $from->getReasonPhrase());
    }

    /**
     * The component of the class that declares the route Moodle's router is
     * dispatching, such as `local_example`; an empty string when there is none.
     * It reads the callable of the dispatched route, never a path segment or an
     * attribute the caller set.
     *
     * Moodle's route loader registers a route as `[class, method]` from 5.1 on;
     * an invokable object and a `Class::method` or Slim `Class:method` string
     * resolve too. Any other callable, such as a closure, has no component.
     */
    private static function dispatchedComponent(ServerRequestInterface $request): string
    {
        if (!class_exists(RouteContext::class)) {
            return '';
        }

        $route = RouteContext::fromRequest($request)->getRoute();
        $method = $route === null ? null : self::routeMethod($route->getCallable());

        if (!$method instanceof ReflectionMethod) {
            return '';
        }

        return explode('\\', ltrim($method->getDeclaringClass()->getName(), '\\'))[0];
    }

    /**
     * The method a route callable runs, or null when it is not a class method.
     */
    private static function routeMethod(mixed $callable): ?ReflectionMethod
    {
        if (\is_string($callable)) {
            $callable = preg_split('/::?/', $callable, 2);
        }

        if (\is_object($callable) && !$callable instanceof Closure) {
            $callable = [$callable, '__invoke'];
        }

        if (!\is_array($callable) || \count($callable) !== 2) {
            return null;
        }

        [$target, $name] = array_values($callable);

        if ((!\is_object($target) && (!\is_string($target) || !class_exists($target))) || !\is_string($name) || !method_exists($target, $name)) {
            return null;
        }

        return new ReflectionMethod($target, $name);
    }

    /**
     * The framework's error envelope with status 500 and no detail.
     */
    private static function errorResponse(ResponseInterface $response): ResponseInterface
    {
        $body = (new Psr17Factory())->createStream(json_encode([
            'success' => false,
            'error' => ErrorCode::SERVER_ERROR,
            'message' => 'Internal Server Error',
        ], JSON_THROW_ON_ERROR));

        return $response
            ->withBody($body)
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(500);
    }
}
