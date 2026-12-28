---
title: "The framework router is primary; Moodle's native router gets a bridge that converts to HttpFoundation"
status: accepted
date: 2026-04-08
last-updated: 2026-12-06
lang: en
domains: [routing, http]
deciders: [leadership]
decision: "The framework router serves every controller; a native route forwards to the kernel of its own plugin (the native path is live from Moodle 4.5), converting PSR-7 to Request with HttpFoundationFactory and Response to PSR-7 with PsrHttpFactory, and that path does not stream."
related: ["middag-php-framework:FW-001", "middag-php-framework:FW-002", "middag-php-framework:FW-010", MDL-001, MDL-005, MDL-006, MDL-023]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-017: The framework router is primary; Moodle's native router gets a bridge that converts to HttpFoundation

## Context

Moodle ships a native router (`r.php`, `core\router`) with friendly URLs and its own OpenAPI listing. A route of that router receives a PSR-7 request and returns a PSR-7 response (`core\router::handle_request()`, lib/classes/router.php:251-254 on 4.5, :343-346 on 5.3; `route_controller`, lib/classes/router/route_controller.php:50-56 on 4.5, :38-44 on 5.3). Moodle's router discovers a plugin's `route\api` classes from 4.5 on, so the native path is live on the whole range; the adapter gates only the OpenAPI listing at Moodle 5.1.

The framework already routes every controller through its own kernel, with attribute routes, access control and middleware that work the same on every host (middag-php-framework:FW-001, FW-002). That kernel takes an HttpFoundation `Request` and returns a `Response`; the Moodle entry speaks the same types (MDL-023). Every framework-based plugin boots its own kernel, and two plugins from different vendors can serve one site (middag-php-framework:FW-016). The question is how the two routers coexist, and where the PSR-7 type of Moodle's router is converted.

## Decision

- Every controller is routed by the framework router through the kernel of its own plugin, on every Moodle version. Each framework-based plugin boots its own kernel (MDL-026), so a native route of a plugin reaches that plugin's kernel (its own `Kernel` class) and no other, also in a request that another plugin serves. A consumer that needs Moodle's own router middleware may write native routes itself and reach its services through the DI bridge (MDL-006).
- From Moodle 4.5 on, Moodle's own router discovers the plugin's `route\api` classes, so a native route calls `RouterBridgeSupport::proxyRequest()` with the plugin's own `Kernel` class as its first argument, and it forwards to that kernel (`Kernel::handleRequest()` on the plugin's own class). Only when the running script is Moodle's `r.php`, the first `proxyRequest()` whose plugin is the component of the declaring class of the route Moodle's router is dispatching (`core\router\util::get_route_instance_for_request()`), never a path segment or an attribute the caller set, makes that plugin the serving one, and that call is its host entry; any other call, and any call on another script, is a sub-request (MDL-023), so the controller, its access decision and its middleware are the same whichever router the request came through.
- **Request.** The bridge shapes the incoming PSR-7 request into the request the kernel matches: the path becomes `/api/<path>` taken from the raw URI, the entry-script server parameters are emptied so the framework derives no base path from `r.php`, and the query is rebuilt from the URI. It then converts the result with `HttpFoundationFactory::createRequest()`, applies the scheme, host and port rules of the Moodle entry to the converted request (the origin is that of `$CFG->wwwroot`, MDL-023) and calls `handleRequest(Request): Response` on the plugin's kernel. Forwarding carries the whole request: method, query, headers, cookies, parsed and raw body, uploaded files, attributes, protocol version and server parameters. No PSR-7 attribute marks the converted request as a web-service-token request: only the authenticator decides that, for the main request it checked (MDL-024).
- **Response.** The bridge converts the `Response` with `PsrHttpFactory::createResponse()` and copies it onto the response object Moodle's router passed in: status code and reason phrase, every value of every header (a header the kernel sets replaces the host's header of the same name; other host headers stay) and the body.
- **No streaming on this path.** `PsrHttpFactory` collects a `StreamedResponse` into a memory buffer, and a `BinaryFileResponse` with a `Content-Range` too; only a `BinaryFileResponse` without `Content-Range` is handed over as a file stream. A route that must stream, send a ranged download or hold a connection open is served by the plugin entry (`Kernel::handle()` on the plugin's own class, MDL-023), not by the native router. This is the one documented host exception of the bridge: Moodle's router requires a PSR-7 response.
- **Termination.** The bridge cannot terminate after emission, because Moodle's router emits after the route returns. The termination of the response is registered with Moodle's shutdown manager by the kernel's `handleRequest()` (MDL-023).
- **Failure.** A failure inside the kernel is rendered by the framework (FW-010) and relayed like any response. A failure of the bridge itself (the PSR-7 conversion) yields the same envelope, `{"success": false, "error": "server_error", "message": "Internal Server Error"}`, with status 500 and no detail; the detail goes to the error log, never to the client.
- **What Moodle's router does before the bridge.** It validates the request before the route runs. It drops query parameters the route does not declare and empties an undeclared body, so the bridge rebuilds the query from the URI and parses a url-encoded body again (a multipart POST falls back to `$_POST` and `$_FILES`). It decodes the path, so the bridge forwards the raw path and the framework decodes it once. These are host behaviours the bridge works around, not rules of the framework.
- **Bearer tokens and CORS stay outside the bridge.** From Moodle 5.3, core's `moodle_api_authentication_middleware` reads `Authorization: Bearer` and Moodle answers it on `r.php`. From 4.5 to 5.2 the header reaches the framework (5.0 to 5.2 ship the middleware, but it only checks the cookie login and never reads the header): with a session it is ignored, and a session write belongs on the plugin entry (next item); without a session (a `cookies: false` route) only tokens of the declared `acceptedTokenServices` are accepted and the request is stateless, as a token entry on the plugin endpoint. Token clients call the plugin's own endpoint either way. Moodle sets `Access-Control-Allow-Origin: *` and the native route has no OPTIONS method, so a CORS preflight never reaches the framework and its CORS rules do not apply on that path.
- **Session writes go through the plugin entry.** `r.php` is for reads. From Moodle 4.5.17 and 5.3.2 on, core refuses a mutating request on `r.php` unless it carries the `X-Moodle-Sesskey` header, before the framework sees it. A write that rides the Moodle session (cookie login, sesskey) goes to `<plugin>/index.php`, where the framework's own CSRF check runs.

## Symfony reference

Versions checked: `symfony/psr-http-message-bridge` 7.4 v7.4.24 and 8.1 v8.1.0, `symfony/http-foundation` 7.4 v7.4.25 and 8.1 v8.1.13.

| Behaviour | Symfony 7.4 | Symfony 8.1 |
|---|---|---|
| `HttpFoundationFactory::createRequest()` builds a `Request` from a PSR-7 request | `psr-http-message-bridge Factory/HttpFoundationFactory.php:37` | same |
| `PsrHttpFactory::createRequest()` builds a PSR-7 request from a `Request` | `Factory/PsrHttpFactory.php:68` | same |
| `PsrHttpFactory::createResponse()` buffers a `StreamedResponse` through `ob_start()`; a `BinaryFileResponse` with no `Content-Range` is a file stream | `Factory/PsrHttpFactory.php:153-176` | same |
| `StreamedResponse::sendContent()` runs the callback, so the buffer receives the whole stream | `http-foundation StreamedResponse.php:113` | same |

Moodle host references:

| Behaviour | Moodle 4.5 | Moodle 5.3 |
|---|---|---|
| `r.php` serves through `core\router` | `r.php:54-55` | `public/r.php:53-54` |
| `core\router::handle_request()` and `serve()` use PSR-7 | `lib/classes/router.php:251-254`, `:262-263` | `public/lib/classes/router.php:343-346`, `:354-355` |
| A route controller receives and returns PSR-7 | `lib/classes/router/route_controller.php:50-56` | `public/lib/classes/router/route_controller.php:38-44` |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| The native router path does not stream. | Moodle's router needs a PSR-7 response from the route, and a PSR-7 response is a stream object, not a callback. `PsrHttpFactory` buffers the callback. The plugin entry streams (MDL-023). |
| The bridge works around Moodle's request validation instead of declaring parameters. | Moodle drops undeclared parameters and bodies before the route runs. The proxy route cannot declare the parameters of every framework route. |
| CORS preflight and `Authorization: Bearer` are not served by the bridge. | Moodle answers a preflight before the route, and intercepts a bearer request from 5.3, where its API authentication middleware reads the header. From 4.5 to 5.2 a bearer header reaches the framework and gets the same treatment as on the plugin endpoint. The plugin's own endpoint is the one documented for both. |
| The OpenAPI listing is gated at Moodle 5.1, and the adapter has no method that registers routes. | Moodle 4.5's router already discovers a plugin's `route\api` classes and runs `proxyRequest()`, so the native path itself is live from 4.5; only the listing waits for 5.1. A `register()` that did nothing was removed before 2.0.0: Moodle finds the routes by their namespace. |

## Tests that prove it

| Clause | Test | State |
|---|---|---|
| Every controller is routed by the framework router on every Moodle version; a native route reaches the kernel of its own plugin, also in a request that another plugin serves | tests/Support/RouterBridgeSupportProxyTest (`aNativeRouteReachesTheKernelOfItsPlugin`, `aSecondPluginRouteReachesItsOwnKernel`) | coded |
| The router is reported as absent below 5.1 | tests/Support/RouterBridgeSupportCoverageTest | coded |
| The request is shaped for the kernel: the path becomes `/api/<path>` from the raw URI, the entry-script server parameters are emptied, the query is rebuilt from the URI | tests/Support/RouterBridgeSupportRequestShapingTest (`thePathBecomesApiPathFromTheRawUri`, `theEntryScriptParametersAreEmptied`, `theQueryIsRebuiltFromTheUri`) | coded |
| Moodle's validation is worked around: a url-encoded body is parsed again, a multipart POST falls back to `$_POST` and `$_FILES`, the raw path is forwarded and decoded once | tests/Support/RouterBridgeSupportRequestShapingTest (`aUrlEncodedBodyIsParsedAgain`, `aMultipartPostFallsBackToTheGlobals`, `theRawPathIsDecodedOnce`) | coded |
| Forwarding keeps the whole request and relays the whole response | tests/Support/RouterBridgeSupportProxyTest | coded |
| The bridge converts the request with `HttpFoundationFactory` and the response with `PsrHttpFactory` | tests/Support/RouterBridgeSupportConversionTest (`requestGoesThroughHttpFoundationFactory`, `responseGoesThroughPsrHttpFactory`) | coded |
| The converted request has the origin of `$CFG->wwwroot` whatever the `Host` header says, and a PSR-7 attribute never marks it as a web-service-token request | tests/Support/RouterBridgeSupportConversionTest (`theConvertedRequestHasTheWwwrootOrigin`, `aPsr7AttributeNeverMarksTheRequestStateless`) | coded |
| A `StreamedResponse` and a ranged `BinaryFileResponse` arrive buffered; a `BinaryFileResponse` without `Content-Range` arrives as a file stream | tests/Support/RouterBridgeSupportConversionTest (`streamedResponseIsBufferedOnTheNativePath`, `fileResponseWithoutRangeIsAFileStream`) | coded |
| The response is copied onto Moodle's response: status and reason, every header value (a kernel header replaces the host header of the same name, other host headers stay) and the body | tests/Support/RouterBridgeSupportProxyTest (`aKernelHeaderReplacesTheHostHeaderAndOthersStay`, `everyValueOfEveryHeaderIsCopied`, `statusReasonAndBodyAreCopied`) | coded |
| A failure of the bridge itself (the PSR-7 conversion) uses the framework error envelope, status 500, with no detail; a failure inside the kernel is rendered by the framework and relayed | tests/Support/RouterBridgeSupportProxyTest (`aBridgeFailureUsesTheFrameworkEnvelope`) | coded |
| The forwarded response is terminated at Moodle's shutdown, once | tests/Runtime/KernelTerminateTest (`returningEntriesTerminateAtShutdown`) | coded |
| The proxy is exercised through the real Moodle router on 5.3 | tests/Integration/RouterBridgeMoodleRouterTest | coded |
| Bearer and CORS stay outside the bridge: a bearer header alone never opens a route on `r.php` nor runs a state-changing one; from 5.3 Moodle intercepts a bearer request, from 4.5 to 5.2 a bearer header with a session is ignored; a CORS preflight never reaches the framework; no bridge code handles either | tests/Integration/RouterBridgeMoodleRouterTest (`aBearerHeaderAloneNeverOpensTheNativeRoute`, `aBearerRequestWithASessionIsInterceptedFrom53AndIgnoredBefore`, `aPreflightNeverReachesTheFramework`), tests/Architecture/NoCorsOrBearerHandlingInTheBridgeTest | coded |

## Consumer impact

- **middag-io/moodle consumers (plugins):**
  - a route of Moodle's native router goes to `RouterBridgeSupport::proxyRequest()` from Moodle 4.5 on (Moodle's router discovers the plugin's `route\api` classes), so the framework controller, its access decision and its middleware answer it, from the plugin's own kernel;
  - a route that streams, sends a ranged download or holds a connection open goes through the plugin entry script (`Kernel::handle()` on the plugin's own class, MDL-023), never through the native router;
  - a CORS preflight calls the plugin's own endpoint, not `r.php`;
  - a token client reaches `r.php` only through a native route declared with `cookies: false`, and sends the token in the `X-Middag-Token` header (from 5.3 Moodle takes `Authorization: Bearer` for its own API keys; `wstoken` in the query leaves the token in access logs). Only tokens of the declared `acceptedTokenServices` authenticate there, as on the plugin's own endpoint.
  - a write that rides the Moodle session calls `<plugin>/index.php`, not `r.php` (Moodle 4.5.17 and 5.3.2 on require the `X-Moodle-Sesskey` header there).
- **The Moodle boilerplate:**
  - ships one native route that calls `RouterBridgeSupport::proxyRequest()` and one test that reaches a framework controller through it;
  - serves its streamed download through the plugin entry script.
- **The demo's Moodle shell:**
  - shows the same controller answered through the plugin entry and through the native route from Moodle 4.5 on, and a streamed download that only the plugin entry serves.
