---
title: "The Moodle entry speaks HttpFoundation and emits through a host emitter"
status: accepted
date: 2026-12-04
last-updated: 2026-12-06
lang: en
domains: [moodle, http, security]
deciders: [leadership]
decision: "The Moodle entry builds an HttpFoundation Request, runs the shared Symfony HttpKernel, emits the Response through MoodleResponseEmitter (first header value replaces, Set-Cookie appends, sendContent streams, headers_sent() skips headers) and then terminates; the gate is the framework listener with Moodle strategies, and debug is Moodle's own."
related: ["middag-php-framework:FW-001", "middag-php-framework:FW-008", "middag-php-framework:FW-010", "middag-php-framework:FW-012", "middag-php-framework:FW-014", "middag-php-framework:FW-015", "middag-php-framework:FW-016", "middag-php-framework:FW-020", "middag-php-framework:FW-021", "middag-php-framework:FW-022", "middag-php-framework:FW-024", MDL-017, MDL-022, MDL-024, MDL-025, MDL-026]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-023: The Moodle entry speaks HttpFoundation and emits through a host emitter

## Context

A Moodle plugin entry point (`index.php`) runs after Moodle has already started the session, queued headers of its own and registered its shutdown work. Three things follow.

- **The type at the boundary.** The framework kernel is Symfony's `HttpKernel` (middag-php-framework:FW-001). It takes a `Request` and returns a `Response`. An entry typed on PSR-7 builds a PSR-7 request from globals only to convert it back, and a PSR-7 response cannot stream: `StreamedResponse` and `BinaryFileResponse` would be buffered in memory.
- **Emission is not `Response::send()`.** Symfony's `sendHeaders()` replaces only `Content-Type` and appends every other header (Response.php:344, :354 on 7.4). Moodle has already queued `Content-Type`, `Cache-Control`, `Pragma`, `Expires` and `Accept-Ranges: none` (`send_headers()`, lib/weblib.php:1554-1577 on 4.5, :1626-1649 on 5.3) and the session cookie, so a response sent with `send()` carries two `Cache-Control` headers and a `Range` download is announced with `Accept-Ranges: none` next to `bytes`. `send()` also calls `fastcgi_finish_request()` and `flush()` (Response.php:409-416), but Moodle runs its shutdown work and closes the session after the plugin returns (`core_shutdown_manager::shutdown_handler()`, lib/classes/shutdown_manager.php:171-205 on 4.5, :178-222 on 5.3), so the host owns the end of the request.
- **Who decides what the caller may do.** A kernel subclass with a login check of its own is a second access decision. The framework fixes one gate (middag-php-framework:FW-020) and lets a host plug strategies into it.

The framework ADRs fix the names and signatures this record uses. Where the Moodle entry differs from the framework default, this record says so and gives the reason.

## Decision

### The entry is HttpFoundation in, HttpFoundation out

- **One kernel per plugin.** Each framework-based plugin boots its own kernel: its own container, facade slot, Model slot and component context (middag-php-framework:FW-016). The entry methods below are static methods of `Middag\Moodle\Runtime\Kernel` (`@api`, `abstract`; it implements the framework's `HostKernelInterface`), called on the plugin's own `final class Kernel extends Middag\Moodle\Runtime\Kernel` (MDL-026). The base class keeps its instance per `static::class` and reaches it with `static::` (FW-016), so two plugins never share an instance, and a static entry called on the base class throws `LogicException`. Two plugins from different vendors can serve one site, and a callback of plugin B that runs inside a request of plugin A resolves B's kernel, never A's.
- **The serving plugin.** It is decided from the request Moodle received, never from the order in which kernels are entered (FW-016). Each plugin answers the question for itself, with no kernel, and only a positive answer is written, once, to `Kernel::$servingPlugin`; it never changes afterwards in the process:
  - the script Moodle runs (`realpath()` of `$_SERVER['SCRIPT_FILENAME']`) belongs to the deepest plugin directory that contains it, as `core_component` lists the plugin directories, compared after `realpath()` and on a directory boundary (`local/shop` never matches `local/shop2`); a plugin serves only when that plugin is its component or one of its module plugins, which the plugin's `Kernel` declares in `protected static function modulePlugins(): array` (default empty) and reads without a boot;
  - only when the running script is Moodle's `r.php` (5.1 and newer), the slot stays empty until `RouterBridgeSupport::proxyRequest()`: the plugin serves at the first `proxyRequest()` whose plugin is the component of the declaring class of the route Moodle's router is dispatching (`core\router\util::get_route_instance_for_request()`), never a path segment or an attribute the caller set (MDL-017). On any other script `proxyRequest()` is a sub-request.
- **The host entry.** The host entry is the first `handle()` or `handleReturning()` of the serving plugin on its entry script, or the first `handleRequest()` from the bridge on `r.php`, and it is the only handling that runs as `HttpKernelInterface::MAIN_REQUEST` (FW-016, FW-001). Every other `handleRequest()` or `handleReturning()`, of any plugin and of the serving one too when a callback calls it, runs as `HttpKernelInterface::SUB_REQUEST`, and the entry attaches that plugin's own `Session` with `$request->setSession()` before it handles (FW-016, FW-021). `handle()` anywhere else throws `LogicException`, so no second response is emitted inside another plugin's page. A request that belongs to no plugin (a Moodle page, `lib/ajax/service.php`) has no main request; when a plugin response in it used the session or took a token from the verifier, the adapter sets `Cache-Control: private` on the response it returns, because `SessionCacheControlListener` runs on the main request only.
- **Fatal-error and shutdown guard.** The serving plugin's entry registers the framework's `FatalErrorHandler` and `ShutdownCleanup`, once per process; a plugin that is not the serving one, and a kernel that only answers a callback or a task, registers neither (FW-016). The mark is a boot slot of the adapter (MDL-026).
- `Kernel::handle(?string $baseUrl = null): void` (static, FW-001) builds the `Request` with `request()`, runs the plugin's `HttpKernel`, emits the `Response` through the host emitter and then calls `HttpKernel::terminate($request, $response)`. It never calls `exit` or `die`: the plugin entry returns and Moodle's shutdown manager runs.
- `Kernel::handleReturning(?string $baseUrl = null): Symfony\Component\HttpFoundation\Response` builds the `Request` with `request()` and returns the `Response` without emitting it. Its signature and its body hold no PSR-7 type and build no PSR-7 factory from globals.
- `Kernel::handleRequest(Symfony\Component\HttpFoundation\Request $request): Symfony\Component\HttpFoundation\Response` takes the request from the caller. It reads no global.
- The `HttpKernel` it calls is the `http_kernel` service of the plugin's container, public through the tag `middag.host_entry` (middag-php-framework:FW-001, FW-022). The Moodle adapter ships no class that extends or reimplements Symfony's `HttpKernel`, and no class named `HttpKernel` or `HttpKernelInterface`.
- The entry points are static methods of the plugin's `Kernel`, which boots on its first call (MDL-026). They add no binding.
- **One construction of the request.** `Kernel::request(?string $baseUrl = null): Symfony\Component\HttpFoundation\Request` (`@api`) is the one place that calls `Request::createFromGlobals()` and applies the base URL, the scheme and the host and port rules below. `handle()`, `handleReturning()` and the user callbacks of MDL-024 call it; `Request::createFromGlobals()` is called nowhere else under `src/`. A plugin's kernel builds its own `Request` object: in a request that plugin A serves, a callback of plugin B builds B's request from the same globals and the same `wwwroot` rules, and the two objects share no state.
- **Base URL.** A non-null `$baseUrl` (for example `/local/shop/index.php`) is applied to the `Request` the entry builds, through its `SCRIPT_NAME`, `SCRIPT_FILENAME` and `PHP_SELF` server parameters, before the kernel sees it. It is never set on the router's `RequestContext` alone: `RouterListener` copies the request's base URL into the context on every request (RouterListener.php :72 on both lines; `RequestContext::fromRequest()` :78-80), so a value set only on the context is overwritten. A null `$baseUrl` leaves the base URL to the request.
- **Scheme.** The entry builds the request as HTTPS when Moodle says the site is HTTPS: `is_https()` (lib/weblib.php:218 on 4.5, :220 on 5.3) or `$CFG->sslproxy` (lib/sessionlib.php:99 on both). It sets no trusted proxy and reads no `X-Forwarded-*` header by itself. `Request::isSecure()` (Request.php:1178 on both lines) therefore agrees with the `Secure` flag Moodle puts on its own session cookie, and the redirects and cookies the kernel builds use the same scheme.
- **Host and port.** The entry builds the request with the host and the port of `$CFG->wwwroot`, not with the `Host` header: it sets `HTTP_HOST`, `SERVER_NAME` and `SERVER_PORT` of the request's server parameters from `wwwroot`. `Request::getSchemeAndHttpHost()` therefore answers the origin of `wwwroot` on every site, also behind `$CFG->reverseproxy`, where Moodle does not redirect a request that arrives on another host (lib/setuplib.php:666-690 on 4.5, :673-697 on 5.3) and the `Host` header can be the internal one. The same-origin check (MDL-022) and every absolute URL the router generates use that origin. No trusted proxy and no trusted host is configured, so a forged `Host` header changes nothing the kernel generates.
- **Redirects.** A redirect is a `RedirectResponse` emitted with `Location`. The kernel never calls Moodle's `redirect()` (lib/weblib.php:2083 on 4.5, :2155 on 5.3), which prints a page, closes the session and ends the process.

### The response emitter

- `Middag\Moodle\Http\MoodleResponseEmitter` is `@api` and `final`. It implements `Middag\Framework\Http\Contract\ResponseEmitterInterface` (`emit(Response $response): void`, middag-php-framework:FW-001); the Moodle adapter adds no emitter interface of its own. It takes the PSR-3 logger of the kernel's error logger (the container's logger, never `MoodleLogger`, which echoes through `debugging()`, middag-php-framework:FW-010). `MoodleBootstrap::configure()` binds it as the `ResponseEmitterInterface` service.
- **Status.** The status code goes out through `http_response_code()`. The protocol line is the SAPI's.
- **Header replace policy (the host exception).** For each header name of the response, taken with `ResponseHeaderBag::allPreserveCaseWithoutCookies()`, the first value is sent with `header($line, true)` and each subsequent value with `header($line, false)`. PHP matches the name case-insensitively, so the first value replaces what Moodle queued under that name. A header Moodle queued that the response does not carry stays.
- **`Set-Cookie` appends.** Every cookie of `ResponseHeaderBag::getCookies()` is sent with `header('Set-Cookie: ' . $cookie, false)`. No cookie replaces another, so Moodle's session cookie is never replaced by a response cookie.
- **Cache-Control and Accept-Ranges follow the response.** A Symfony response always carries a `Cache-Control` value (`no-cache, private` by default, ResponseHeaderBag.php:245-253 on 7.4, :241-249 on 8.1), so the first value replaces the one Moodle queued and exactly one `Cache-Control` goes out. `BinaryFileResponse::prepare()` sets `Accept-Ranges: bytes` on a safe method (BinaryFileResponse.php:220-222 on 7.4, :225-227 on 8.1), which replaces Moodle's `Accept-Ranges: none`, so a `Range` request is answered with `206`.
- **A response never weakens a protective header Moodle queued.** The emitter reads what Moodle queued with `headers_list()`. When Moodle queued a `Cache-Control` that carries `no-store` (a page that is not cacheable, `send_headers()`) and the response's `Cache-Control` does not carry it, the emitter adds `no-store` to the value it sends. A header of the response never replaces `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` or `Content-Security-Policy` that Moodle queued: for these names the emitter keeps Moodle's value and logs a warning when the response carried a different one.
- **Headers already sent.** When `headers_sent()` is true, the emitter sends no status, no header and no cookie, still sends the body, and writes one warning to the logger with the file and line `headers_sent()` reports. It never calls `Response::sendHeaders()` in that state: it deprecates on 7.4 (Response.php:319-326) and sends a status line on 8.1 (Response.php:325-331).
- **Body.** The emitter calls `$response->sendContent()` and nothing else for the body. It never casts the body to a string and never touches an output buffer. `StreamedResponse` and `BinaryFileResponse` stream (StreamedResponse.php:113 on both lines, BinaryFileResponse.php:315 on 7.4, :320 on 8.1).
- **End of request.** The emitter never calls `Response::send()`, `fastcgi_finish_request()`, `litespeed_finish_request()` or `flush()`.

### Emission failure and terminate

- `Kernel::handle()` emits, then terminates, in that order, and terminates even when the emitter threw.
- A `Throwable` from `emit()` (a streamed callback that fails halfway) is logged at `error` by the kernel's error logger and is not rethrown by `handle()`. The status and part of the body are already sent, and Moodle's exception page would be appended to a half-sent body, with a trace when `debugdisplay` is on.
- A `Throwable` from `terminate()` is logged and not rethrown, for the same reason: the response is already out. `HttpKernel::terminate()` rethrows (HttpKernel.php:111-124 on 7.4, :114-126 on 8.1), so the entry catches it.
- `handleReturning()` and `handleRequest()` do not emit, so they cannot terminate after emission. Each registers the plugin's `HttpKernel::terminate($request, $response)` with `core_shutdown_manager::register_function()` (lib/classes/shutdown_manager.php:161 on 4.5, :165 on 5.3). Moodle runs these functions in the shutdown handler, before it closes the session, and catches and logs a throwable from one (:171-205 on 4.5, :178-222 on 5.3). `handle()` terminates inline and registers nothing, so `kernel.terminate` is dispatched once per response. `services_resetter` runs on `kernel.terminate` (middag-php-framework:FW-016), so state does not leak into the next response.

### The native router bridge

On Moodle 5.1 or newer the native router bridge converts PSR-7 to `Request` with `HttpFoundationFactory` and `Response` to PSR-7 with `PsrHttpFactory`, calls `handleRequest()` on the plugin's kernel, and does not stream. That path is a documented host exception because Moodle's router requires a PSR-7 response from a route (`core\router::handle_request(): ResponseInterface`, lib/classes/router.php:251-254 on 4.5, :343-346 on 5.3). The rules are in MDL-017.

### The gate is the framework's, with Moodle strategies

- The Moodle adapter has no `HttpKernel` subclass and no gate listener of its own. Each plugin's kernel runs the framework's gate with the plugin's own strategies; no plugin reads another plugin's gate. Access is decided by `RouteAccessListener` on `kernel.controller` at priority 128 through `AccessGate::decide()` (middag-php-framework:FW-020). Moodle plugs strategies into it: the `MoodleAuthenticator`, the `MoodleCapabilityChecker` and the sesskey verifier that `MoodleBootstrap::configure()` binds. The web-service token step is inside the Moodle authenticator, not a step before the gate. MDL-024 fixes what each strategy decides, the order of the three decisions and the refusal codes.
- The order of the listeners the Moodle kernel runs on `kernel.controller` is the framework's (middag-php-framework:FW-001, FW-014): gate (128), token share (118, middag-php-framework:FW-021), route middleware (64), then the Moodle pre-handle listener and the controller lifecycle listener (40). The pre-handle listener (`@internal`, `MoodlePreHandleListener`) calls `preHandle()` on a controller that implements `MoodleControllerInterface`. It carries the course and enrolment check of `require_login($course, $cm)` (lib/moodlelib.php:2254 on 4.5, :2259 on 5.3). No Moodle listener uses priority 64 or above on `kernel.controller`; `ReservedListenerPriorityPass` fails the compile otherwise (middag-php-framework:FW-001).
- A refused request never reaches the pre-handle listener: the gate replaces the controller and stops propagation (middag-php-framework:FW-001, `RefuseController`).

### Debug comes from Moodle

- `MoodleBootstrap::configure()` sets the container parameter `kernel.debug` that `HttpKernelFactory` reads (middag-php-framework:FW-001) to the value of `MoodleContainerCache::debug()` (MDL-026), which is `!empty($CFG->debugdisplay) && debugging('', DEBUG_DEVELOPER)`. The container build and the dump key read that one value, so the key and the container never disagree. `debugging()` with an empty message prints nothing and is true when `$CFG->debug` is `-1` or at least `DEBUG_DEVELOPER`, or when the current user is listed in `$CFG->debugusers` (lib/weblib.php:2461-2472 on 4.5, :2533-2544 on 5.3; `DEBUG_DEVELOPER`, lib/setuplib.php:40 on both).
- The kernel never reads the environment name for this decision. A site that shows developer debugging on the page already shows traces to that user, so the `debug` member of a 5xx error body (middag-php-framework:FW-010) adds nothing Moodle does not already print. A site with `debugdisplay` off, or a user outside `debugusers`, gets the status text only.
- The flag is part of the compiled-container key (MDL-026), so a change of debug settings selects another dump.

## Symfony reference

Versions checked: `symfony/http-foundation` and `symfony/http-kernel` 7.4 v7.4.25 and 8.1 v8.1.13, `symfony/routing` 7.4 v7.4.24 and 8.1 v8.1.5, `symfony/psr-http-message-bridge` 7.4 v7.4.24 and 8.1 v8.1.0. "same" means the line is the same on both lines.

| Behaviour | Symfony 7.4 | Symfony 8.1 |
|---|---|---|
| `Response::sendHeaders()` replaces only `Content-Type`; others append; cookies append | `http-foundation Response.php:344`, `:354`, `:364` | `Response.php:349`, `:359`, `:369` |
| `sendHeaders()` after headers were sent: deprecation on 7.4, status line on 8.1 | `Response.php:319-326` | `Response.php:325-331` |
| `Response::send()` ends with `fastcgi_finish_request()` or `flush()` | `Response.php:400-416` | `Response.php:405-421` |
| `sendContent()` and streamed bodies | `Response.php:386`; `StreamedResponse.php:113`; `BinaryFileResponse.php:315` | `Response.php:391`; `StreamedResponse.php:113`; `BinaryFileResponse.php:320` |
| `prepare()` empties a HEAD response and sets `Accept-Ranges` for files | `Response.php:277`; `BinaryFileResponse.php:188`, `:220-222`; range handling `:258` | `Response.php:283`; `BinaryFileResponse.php:193`, `:225-227`, range handling `:263` |
| Header names with their case, without cookies; cookies; default `Cache-Control` | `ResponseHeaderBag.php:58`, `:197`, `:245-253` | `ResponseHeaderBag.php:58`, `:197`, `:241-249` |
| `HttpKernel::handle()` and `terminate()` (which rethrows) | `http-kernel HttpKernel.php:70`, `:111-124` | `HttpKernel.php:73`, `:114-126` |
| `Request::createFromGlobals()`, `setTrustedProxies()`, `isSecure()`, `getSchemeAndHttpHost()` reads the server parameters | `http-foundation Request.php:298`, `:619`, `:1178` | `Request.php:340`, `:649`, `:1178` |
| Base URL comes from the request's server parameters and is reset on `duplicate()` | `Request.php:1949` (`prepareBaseUrl()`), `:490`, `:518` | `Request.php:1942`, `:520`, `:548` |
| `RouterListener` copies the request into the `RequestContext` on every request | `http-kernel EventListener/RouterListener.php:72`; `routing RequestContext.php:78-80` | `RouterListener.php:72`; `RequestContext.php:78-80` |
| `HttpFoundationFactory::createRequest()` and `createResponse()` | `psr-http-message-bridge Factory/HttpFoundationFactory.php:37`, `:110` | same |
| `PsrHttpFactory::createRequest()`; `createResponse()` buffers a `StreamedResponse` through `ob_start()` and streams a `BinaryFileResponse` with no `Content-Range` from the file | `Factory/PsrHttpFactory.php:68`; `:153-176` | same |

Moodle host references:

| Behaviour | Moodle 4.5 | Moodle 5.3 |
|---|---|---|
| `send_headers()` queues `Content-Type`, `Cache-Control` (`no-store` for a page that is not cacheable), `Pragma`, `Expires`, `Accept-Ranges: none`, `X-Frame-Options`, `Referrer-Policy` | `lib/weblib.php:1554-1587` | `public/lib/weblib.php:1626-1659` |
| `X-Content-Type-Options: nosniff` is queued at setup | `lib/setup.php:947` | `public/lib/setup.php:945` |
| `is_https()`; `$CFG->sslproxy` decides the `Secure` cookie flag | `lib/weblib.php:218`; `lib/sessionlib.php:99` | `public/lib/weblib.php:220`; `public/lib/sessionlib.php:99` |
| `redirect()` prints a page and ends the request | `lib/weblib.php:2083` | `public/lib/weblib.php:2155` |
| `debugging()`, `DEBUG_DEVELOPER`, `debugusers` | `lib/weblib.php:2461-2472`; `lib/setuplib.php:40` | `public/lib/weblib.php:2533-2544`; `public/lib/setuplib.php:40` |
| Shutdown manager: custom functions, then session close | `lib/classes/shutdown_manager.php:161`, `:171-205` | `public/lib/classes/shutdown_manager.php:165`, `:178-222` |
| `require_login()` | `lib/moodlelib.php:2254` | `public/lib/moodlelib.php:2259` |
| The native router returns a PSR-7 response | `lib/classes/router.php:251-254`, `:262-263` | `public/lib/classes/router.php:343-346`, `:354-355` |
| `r.php` serves the native router; the route being dispatched is read from the request | `r.php` (5.1 and newer only); `lib/classes/router/util.php` (`get_route_instance_for_request()`) | none | `public/r.php:53-54`; `public/lib/classes/router/util.php:238` |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| `MoodleResponseEmitter` replaces the first value of each header and does not follow Symfony's append rule. | Moodle queues headers before the plugin runs. Appending would send two `Cache-Control` values and `Accept-Ranges: none` next to `bytes`. The framework names this host exception (middag-php-framework:FW-001). |
| The emitter keeps Moodle's `no-store` and four security headers that the response would replace or weaken. | The first-value-replaces rule is for headers the response owns. A response must not turn a non-cacheable Moodle page cacheable or loosen the site's framing, referrer and content-type policy, so for these names Moodle's value stays and the difference is logged. |
| The emitter does not call `fastcgi_finish_request()` or `flush()`. | Moodle runs its shutdown work and closes the session after the plugin returns. Moodle runs shutdown work after the plugin returns and the host owns the end of the request, so the emitter leaves it to the host. |
| The native router bridge buffers a `StreamedResponse`. | Moodle's router needs a PSR-7 response from the route, and `PsrHttpFactory` collects the stream into memory (PsrHttpFactory.php:162-176). A controller that streams large or long-lived output uses the plugin entry, which emits through `sendContent()`. |
| `handle()` does not rethrow a failure of `emit()` or `terminate()`. | The response is already out; a rethrow lets Moodle append its exception page to it. Symfony's `terminate()` rethrows. The failure is logged by the kernel's error logger. |
| The request takes its host and port from `$CFG->wwwroot`, not from the `Host` header. | Behind `$CFG->reverseproxy` Moodle does not redirect a request that arrives on another host, so the header can be the internal name, which breaks the same-origin check and every absolute URL. Trusting `X-Forwarded-Host` instead would reopen host poisoning. |
| `$baseUrl` stays an argument of `handle()` and `handleReturning()`. | The framework kernel has no base path option and the host builds the request with its base path (middag-php-framework:FW-001). Moodle entries (`/local/shop/index.php`) differ per plugin, so the entry applies the value to the request it builds. |
| The pre-handle listener belongs to the Moodle adapter and runs at priority 40, not at the gate's priority. | The course and enrolment check needs the course and the activity module, which no framework port expresses. It runs after the gate and before the arguments (middag-php-framework:FW-014). |

## Tests that prove it

| Clause | Test | State |
|---|---|---|
| `handleReturning()` returns an HttpFoundation `Response` and `handleRequest()` takes a `Request`; no PSR-7 type in either signature | tests/Runtime/KernelEntrySignaturesTest (`handleReturningReturnsAnHttpFoundationResponse`, `handleRequestTakesAnHttpFoundationRequest`, `noPsr7TypeAppearsInTheEntrySignatures`) | coded |
| `handle()` emits through the host emitter, then terminates; it never calls `exit` | tests/Runtime/KernelHandleTest (`handleEmitsThenTerminates`, `handleNeverEndsTheProcess`) | coded |
| `handleRequest()` reads no global | tests/Runtime/KernelEntrySignaturesTest (`handleRequestReadsNoGlobal`) | coded |
| The Moodle adapter ships no subclass of Symfony's `HttpKernel` and no `HttpKernel` or `HttpKernelInterface` class | tests/Architecture/NoKernelSubclassTest | coded |
| Each plugin has its own `Kernel` instance, container and `Request`; two plugins in one process share no entry state, and a callback of the second plugin resolves its own kernel | tests/Integration/TwoPluginsOneProcessTest (`eachPluginHasItsOwnKernelAndRequest`) | coded |
| The serving plugin comes from the received request and not from the first kernel entered; a callback before the route file does not become it; the deepest plugin directory decides,  a sibling with a common prefix does not, a symlinked plugin directory still serves and a module plugin's entry is served by its plugin; a negative answer is not recorded; on `r.php` only the proxy call for the dispatched route's component is the entry, and elsewhere a proxy call is a sub-request; `handleReturning()` on the entry script is the host entry; a request of no plugin has no main request and a plugin response that used the session or took a verifier token leaves `private`; any other handling is a `SUB_REQUEST` that carries its plugin's session and writes no Inertia, flash or CSRF state, and leaves `private` when it used the session or took a verifier token, also inside another plugin's request (FW-016); a nested handling of the serving plugin is a sub-request; `handle()` outside the entry throws | tests/Runtime/KernelServingPluginTest (`theServingPluginIsNotTheFirstKernelEntered`, `aCallbackBeforeTheRouteFileDoesNotBecomeTheServingPlugin`, `theDeeperComponentServes`, `aSiblingDirectoryWithACommonPrefixIsNotTheServingPlugin`, `aPluginInsideAnotherPluginsDirectoryServesItsOwnScript`, `aNegativeAnswerIsNotRecorded`, `aProxyCallOutsideTheRouterScriptIsASubRequest`, `aProxyCallOfAnotherPluginDoesNotTakeTheEntry`, `handleReturningOnTheEntryScriptIsTheHostEntry`, `aSymlinkedPluginDirectoryStillServes`, `aModulePluginEntryIsServedByItsPlugin`, `aRequestOfNoPluginHasNoMainRequest`, `aSubRequestThatEmbedsATokenIsMarkedPrivate`, `aNoPluginResponseThatUsedTheSessionIsPrivate`, `aNoPluginResponseThatTookAVerifierTokenIsPrivate`, `aSubRequestStillHasItsSession`, `aNestedHandleOfTheServingPluginIsASubRequest`, `anEmittingHandleOutsideTheEntryThrows`) | coded |
| Two plugins register one fatal-error and shutdown guard; a plugin that is not the serving one, a callback and a task register none | tests/Runtime/KernelShutdownGuardTest (`twoPluginsRegisterOneShutdownGuard`, `aGuestPluginRegistersNoFatalErrorHandler`) | coded |
| `Request::createFromGlobals()` is called only by `Kernel::request()`, which `handle()`, `handleReturning()` and the user callbacks use | tests/Architecture/NoRequestFromGlobalsOutsideTheEntryTest | coded |
| A non-null `$baseUrl` reaches the kernel's request and survives `RouterListener`; null leaves it to the request | tests/Runtime/KernelBaseUrlTest (`baseUrlIsAppliedToTheRequest`, `baseUrlSurvivesTheRouterListener`, `nullBaseUrlKeepsTheRequestBase`) | coded |
| The request is HTTPS when `is_https()` or `sslproxy` says so; no trusted proxy is set | tests/Runtime/KernelRequestSchemeTest | coded |
| The request origin is that of `$CFG->wwwroot` on every site, also behind `$CFG->reverseproxy`, and a forged `Host` header changes no generated URL | tests/Runtime/KernelRequestHostTest (`theRequestOriginIsWwwrootBehindAReverseProxy`, `aForgedHostHeaderDoesNotChangeGeneratedUrls`) | coded |
| A redirect is a `RedirectResponse` with `Location`; Moodle's `redirect()` is never called | tests/Runtime/KernelRedirectTest | coded |
| `MoodleResponseEmitter` implements the framework `ResponseEmitterInterface` and adds no interface | tests/Http/MoodleResponseEmitterTest (`implementsTheFrameworkInterfaceOnly`) | coded |
| The first value of each header replaces what Moodle queued; subsequent values append; a header Moodle queued and the response lacks stays | tests/Http/MoodleResponseEmitterTest (`firstValueReplacesAndSubsequentValuesAppend`, `unrelatedMoodleHeadersStay`) | coded |
| `Set-Cookie` always appends and never replaces Moodle's session cookie | tests/Http/MoodleResponseEmitterTest (`setCookieAppendsAndNeverReplaces`) | coded |
| Exactly one `Cache-Control` goes out, the response's; a ranged file download is answered `206` with `Accept-Ranges: bytes` | tests/Http/MoodleResponseEmitterTest (`oneCacheControlReachesTheClient`), tests/Http/BinaryFileRangeEmissionTest | coded |
| A `no-store` that Moodle queued is kept in the value that goes out; `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and `Content-Security-Policy` that Moodle queued are not replaced, and a different response value is logged | tests/Http/MoodleResponseEmitterTest (`noStoreQueuedByMoodleIsKept`, `securityHeadersOfTheSiteAreNotReplaced`) | coded |
| With headers already sent: no status, header or cookie; the body still goes out; one warning with file and line | tests/Http/MoodleResponseEmitterTest (`headersAlreadySentSkipsHeadersAndKeepsTheBody`, `headersAlreadySentLogsOneWarning`) | coded |
| The body goes through `sendContent()`; `StreamedResponse` and `BinaryFileResponse` stream; output buffers are untouched | tests/Http/StreamedResponseEmissionTest | coded |
| The emitter never calls `send()`, `fastcgi_finish_request()` or `flush()` | tests/Http/MoodleResponseEmitterTest (`neverEndsTheRequest`) | coded |
| The emitter passes the framework conformance kit over a child web server | tests/Conformance/MoodleResponseEmitterConformanceTest (extends `ResponseEmitterConformanceTestCase`) | coded |
| A throwable from `emit()` or `terminate()` is logged by the error logger and not rethrown; `terminate()` runs after a failed `emit()` | tests/Runtime/KernelEmissionFailureTest | coded |
| `handleReturning()` and `handleRequest()` register the plugin's termination with Moodle's shutdown manager; `handle()` registers none; `kernel.terminate` is dispatched once per response | tests/Runtime/KernelTerminateTest (`returningEntriesTerminateAtShutdown`, `handleTerminatesInlineOnce`) | coded |
| The bridge converts with `HttpFoundationFactory` and `PsrHttpFactory` and buffers a streamed response | tests/Support/RouterBridgeSupportConversionTest | coded |
| No class of the Moodle adapter other than the framework gate decides access: the gate runs at 128, the token share at 118, route middleware at 64, the pre-handle and lifecycle listeners at 40; no Moodle listener sits at 64 or above | tests/Http/KernelListenerOrderTest | coded |
| The pre-handle listener calls `preHandle()` after the gate, and a refused request never reaches it; the enrolment check of `require_login($course, $cm)` runs there (also asserted by MDL-024 and MDL-026) | tests/Http/EventListener/MoodlePreHandleListenerTest (`preHandleRunsAfterTheGate`, `aRefusedRequestSkipsPreHandle`, `theCourseCheckRunsAfterTheGate`, `theEnrolmentCheckRunsBeforeArgumentsAndAction`) | coded |
| The web-service token step is inside the authenticator, not before the gate (MDL-024) | tests/Http/KernelListenerOrderTest (`noStepRunsBeforeTheGate`) | coded |
| `kernel.debug` is the value of `MoodleContainerCache::debug()`: true only with `debugdisplay` on and `debugging('', DEBUG_DEVELOPER)` true, for `$CFG->debug` of `-1`, `DEBUG_DEVELOPER` and `debugusers`, and false otherwise | tests/Runtime/MoodleBootstrapDebugTest | coded |
| The `debug` member reaches a 5xx body only when `kernel.debug` is true; a 4xx never carries it | tests/Http/KernelDebugErrorBodyTest | coded |

## Consumer impact

**middag-io/moodle consumers (plugins)**
- The plugin's `Kernel` class has `handleReturning()` that returns a `Symfony\Component\HttpFoundation\Response` and `handleRequest()` that takes a `Request`. Code that reads PSR-7 methods from them moves to HttpFoundation. `$baseUrl` stays.
- The plugin's `index.php` calls `Kernel::handle()` on the plugin's own `Kernel` class (MDL-026). A plugin that returns the response to its own pipeline calls `handleReturning()` from its entry script, which is then its host entry, and emits through `MoodleResponseEmitter`; its termination runs at Moodle's shutdown.
- A plugin does not subclass Symfony's `HttpKernel` and does not add a gate listener. It supplies strategies and a capability map (MDL-024) and registers listeners with Symfony tags below priority 64 on `kernel.controller`.
- A response that sets `Cache-Control`, cookies or `Accept-Ranges` is emitted with the replace policy above. A response that carries two `Cache-Control` values leaves with the first one. A response cannot remove the `no-store` Moodle queued or replace the framing, referrer, content-type and content-security headers of the site.
- A user callback outside the kernel (MDL-024) builds its request with the plugin's `Kernel::request()`, so it gets the same scheme, host and base URL as an entry. With two plugins on one site, each plugin's callbacks use that plugin's kernel.

**Moodle boilerplate**
- The entry file shows the entry code: the plugin's `Kernel::handle()`, and nothing that calls `exit`. It carries one test that drives a request through `handleRequest()` and reads the headers back.
- The boilerplate's own `index.php` builds no request and emits no response.

**Demo's Moodle shell**
- The Moodle shell enters through its plugin `Kernel::handle()` and shows the same `domain/` code as the standalone and WordPress shells. Its end-to-end suite adds a streamed download and a ranged file download, which run through `MoodleResponseEmitter` and would be buffered by the native router bridge.

## Amendments

- **2026-12-06.** `Middag\Moodle\Runtime\Kernel` is `@api`, no longer `@experimental`: middag-io/framework 2.0.0-rc.14 promotes `HostKernelInterface` to `@api` and retires the experimental tier (MDL-002).
