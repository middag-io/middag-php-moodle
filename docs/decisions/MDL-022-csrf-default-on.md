---
title: 'CSRF: sesskey verification on by default, verified inside the framework gate'
status: accepted
date: 2026-11-05
last-updated: 2026-12-04
lang: en
domains: [moodle, http, security]
deciders: [leadership]
decision: 'Every non-safe request that rides a Moodle session carries a valid sesskey; the check is the third step of the framework access gate (after login and capability), runs through a sesskey verifier on the framework verification port, accepts the token from a header, the payload or the query, answers 403 with error csrf_token_mismatch, exempts GET, HEAD and OPTIONS and web-service-token requests, and is waived only by an opt-out declared in the concrete controller.'
related: [MDL-017, MDL-019, MDL-024, "middag-php-framework:FW-020", "middag-php-framework:FW-021"]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-022: CSRF: sesskey verification on by default, verified inside the framework gate

## Context

A Moodle session is a cookie, and a cookie rides every request the browser sends to the site, including one that a third-party page forges. Moodle's answer is the sesskey: a per-session value that formslib, `M.cfg.sesskey` and every core action URL already carry. Four facts decide how the Moodle adapter checks it.

1. **The check belongs in one place.** The framework runs login, capability and CSRF in this order in `AccessGate::decide()`, from a listener on `kernel.controller` that runs before middleware and argument resolution (FW-020). A check that lives in a controller method runs only on the paths that call that method, and a mutation that returns through a redirect never calls it.
2. **The framework owns the verification port.** `CsrfTokenVerifierInterface` is what the gate calls, and `AbstractCsrfTokenVerifier` owns the safe-method rule, the same-origin check and the candidate loop, so every host answers the same way (FW-021). A host supplies the token source and the comparison.
3. **Moodle's own transport is narrow.** `require_sesskey()` reads `required_param('sesskey')`, that is `$_GET` and `$_POST` only (identical from 4.5 to 5.3). A token sent as a header or inside a JSON body is invisible to it, and `confirm_sesskey()` returns true for any user flagged `ignoresesskey`.
4. **Not every request has a session.** A web-service request authenticates by token and has no session cookie, so there is nothing for a third-party page to ride.

## Decision

1. **CSRF is verified in the gate.** The adapter binds `MoodleSesskeyVerifier` (`@internal`), which extends `AbstractCsrfTokenVerifier` and keeps its final `isRequestValid()`, as the `CsrfTokenVerifierInterface` of the framework gate (MDL-024). Each plugin binds its own verifier over its own authenticator, in its own container (MDL-026); the sesskey they compare with is Moodle's one value per session, so two plugins on one site validate the same token. The controller bases verify nothing: `$requireSesskey`, `setRequireSesskey()` and `verifyCsrf()` do not exist.
2. **Safe methods are exempt.** `GET`, `HEAD` and `OPTIONS` pass. A request is safe only when its real method is safe, so a POST that carries a method override to a safe method is checked.
3. **The token is read from five places.** In this order and without empty values: the `X-CSRF-Token` header, the `X-XSRF-TOKEN` header, `_token` from the payload (form body or JSON body), `sesskey` from the payload and `sesskey` from the query. The request is valid when any candidate validates, so the `X-XSRF-TOKEN` header that an HTTP client echoes on its own does not hide a correct `sesskey` field.
4. **The comparison is the session's sesskey, in constant time.** The verifier reads the value with `sesskey()` only when the host session is active (`hostSessionActive()`, MDL-025). A visitor who is not logged in has a Moodle session and a sesskey, so a POST to a public route validates with it. An entry without a session (`NO_MOODLE_COOKIES`) has no sesskey: nothing validates there, and a route on such an entry passes the CSRF step only as a stateless request or with an opt-out. An empty candidate or an empty sesskey never validates. `$USER->ignoresesskey` is not honoured. `require_sesskey()` stays available to code that wants Moodle's parameter-only behaviour, and the verifier never calls it.
5. **The same-origin check applies.** `Sec-Fetch-Site`, `Origin` and `Referer` are checked as FW-021 fixes them, and a mismatch is a refusal even when the token is valid. Origin alone never replaces the token. The request's own origin is that of `$CFG->wwwroot` on every site, also behind `$CFG->reverseproxy`, because the entry builds the request from `wwwroot` and not from the `Host` header (MDL-023), so a POST from the public origin is accepted behind a proxy and no forwarded-host header is trusted.
6. **A refusal is 403 with `csrf_token_mismatch`.** The gate throws `MiddagCsrfTokenMismatchException`, rendered with status 403 and `error = csrf_token_mismatch` in JSON, Inertia and browser formats. A page request keeps Moodle's `invalidsesskey` text in the body. The status is not 419: 403 is what the rest of the adapter answers for an authorization failure.
7. **Exemptions.**

| Exemption | Signal | Why |
|---|---|---|
| Safe method | `GET`, `HEAD`, `OPTIONS` by the real method | A safe request changes nothing |
| Web-service token request | `MoodleAuthenticator::isStateless(Request $request): bool` (`@internal`), true only for a main request for which Moodle accepted a token inside `MoodleAuthenticator::check()`, or for an external function under `WS_SERVER` (MDL-024, rules 11 and 12a) | No session cookie, so nothing to ride; capability is still checked |
| Opt-out in the concrete controller | `#[Csrf(disabled: true)]`, with the path rule of `#[Auth(login: false)]`, read by the gate as a requirement of the decided action | A route or a callback action that must stay open, declared on the action |

   A route that is public by `#[Auth(login: false)]` is not exempt. It needs the sesskey for a POST unless it opts out. A request on a session entry is never exempt for carrying an `Authorization` header: only `isStateless()` exempts a request, and only `check()` makes a request stateless.
8. **Web-service requests are stateless, and only the authenticator says so.** The web-service token step is inside `MoodleAuthenticator::check()`. The port methods take no request (FW-020), so the authenticator receives the `RequestStack` by constructor. It keeps in a `WeakMap`, keyed by the main request of the stack (`RequestStack::getMainRequest()`), the requests for which Moodle accepted a token on an entry that has no Moodle cookies (MDL-024, rule 11) and the external functions that Moodle's web-service server authenticated under `WS_SERVER` (rule 12a), and exposes `isStateless(Request $request): bool`, which answers for the main request: a sub-request has the state of its main request. With an empty stack the authenticator throws `LogicException` and never falls back to a process-wide flag; a callback outside the kernel has a main request because `decideForAction()` pushes the one it built onto the stack (MDL-024). There is no request attribute: a value on the request (a route placeholder, a PSR-7 attribute copied by the native router bridge, a request built by the caller of the kernel's `handleRequest()`) cannot make a request stateless. The sesskey verifier receives the authenticator by constructor and implements the framework hook `statelessRequestIsValid()`: true, without reading a token, when `isStateless($request)` is true, null otherwise. The framework consults the hook only when the host session storage (`MoodleSessionStorage`, given by `useHostSession()` in the framework's `AccessConfigurationPass`) says no Moodle session is open; with a session open the origin check and the token decide. Without an ambient credential the hook runs after the safe-method check and before the origin check, so a token request is accepted from any origin, as with a stateless firewall in Symfony: the `wstoken` or the `Bearer` header is never sent by the browser on its own, so a cross-origin page cannot forge it. With an ambient credential (an `Authorization` scheme other than `Bearer`; `PHP_AUTH_USER`, `PHP_AUTH_DIGEST`, `AUTH_TYPE` or `REMOTE_USER` from the server, also with the `REDIRECT_` prefix of an internal redirect and read from `$_SERVER` and `$_ENV` too; or a verified TLS client certificate, `SSL_CLIENT_VERIFY` `SUCCESS`) the origin check runs first, whatever the hook answers. A request on a public route never runs `check()`, so it is never stateless. The gate does not read the state. The capability step still runs for the token's user (MDL-024).
9. **The opt-out is a requirement of the decided action.** The only opt-out is the framework's `#[Csrf(disabled: true)]`, which the reader turns into the `csrfExempt` requirement of the action the gate decides: the route's action on the main request, the callback's action in `decideForAction()`. The verifier never reads the route of the request (`_controller`), so the opt-out of the route served by the main request never carries to a callback that decides another action in the same request, and an action that opts out is exempt when a callback decides it outside the kernel. The Moodle attribute `#[Sesskey]` is removed: the framework gives an adapter no hook into the requirements of a route, so a Moodle spelling of the opt-out could only be read from the request. The full rule is in MDL-024.
10. **The token is published two ways.** The shared Inertia prop `csrfToken` (the framework's name, shared after the gate accepted the request) and a JS-readable `XSRF-TOKEN` cookie written by the framework's `XsrfCookieListener`. The value of both is the sesskey. The client echoes the cookie back as `X-XSRF-TOKEN`, so Inertia visits satisfy the gate with no client change.
11. **The cookie follows the Moodle site, and a response that shares the token is never public.** `Secure` when `wwwroot` is https or `$CFG->sslproxy` is set; `Path` is Moodle's session cookie path; `SameSite=Lax`; not `HttpOnly`. The cookie is absent from a 5xx response and from a request without a sesskey: an `@internal` adapter listener on `kernel.response` removes it there, never touching the request attribute `_middag_csrf_token`, which is what makes the framework turn the response `private` (FW-021). A response that shares the token (the route did not opt out) leaves as `private, must-revalidate, max-age=0` even when the controller marked it `public` or gave it an `s-maxage`. A route that a shared cache may serve declares `#[Csrf(disabled: true)]` in the concrete controller, so no token is shared and no cookie is written. The opt-out header `Symfony-Session-NoAutoCacheControl` has no effect on a route that shares the token: when the request carries `_middag_csrf_token`, the adapter listener at -150 removes that header from the response, so `SessionCacheControlListener` (-1000) turns the response `private` like any other. The cookie stays. A route that needs the header declares `#[Csrf(disabled: true)]`.

### What this record needs from the framework

- `AbstractCsrfTokenVerifier::isRequestValid()` is `final` and consults the protected hook `statelessRequestIsValid()` before the origin check when the request carries no ambient credential, after it when it carries one, and only when `useHostSession()` gave it a host storage that says no session is open. The Moodle verifier implements the hook and nothing else of the decision.
- `XsrfCookieListener` runs on `kernel.response` at priority -100 and `SessionCacheControlListener` at -1000 (FW-021), so the adapter listener at -150 sits between them.
- `ResponseHeaderBag::removeCookie()` removes the cookie by name and path (Symfony), so the adapter removes it by the Moodle cookie path of rule 11, and `ResponseHeaderBag::remove()` removes the opt-out header.
- `SessionCacheControlListener` does nothing when the opt-out header is present (FW-021), which is why the adapter listener removes the header before it runs.

## Symfony reference

Versions: `symfony/http-foundation` v7.4.25 and v8.1.13; `symfony/security-http` v7.4.24 and v8.1.12; `symfony/security-csrf` v7.4.25 and v8.1.0. Paths are inside each package.

| Our piece | Symfony name | 7.4 | 8.1 | Behaviour that differs between 7.4 and 8.1 |
|---|---|---|---|---|
| Per-route CSRF attribute (the framework checks in the gate instead) | `IsCsrfTokenValid`; `IsCsrfTokenValidAttributeListener` | `security-http` `Attribute/IsCsrfTokenValid.php:16-17`; `EventListener/IsCsrfTokenValidAttributeListener.php:36`, `:56`, `:63` | `Attribute/IsCsrfTokenValid.php:17-18`; `EventListener/IsCsrfTokenValidAttributeListener.php:47`, `:73`, `:80` | 8.1 also dispatches per attribute |
| CSRF for a login passport only, with a badge | `CsrfProtectionListener::checkPassport()` | `security-http` `EventListener/CsrfProtectionListener.php:33-49` | same lines | none |
| Same-origin check | `SameOriginCsrfTokenManager::isValidOrigin()` | `security-csrf` `SameOriginCsrfTokenManager.php:236` | `SameOriginCsrfTokenManager.php:261` | same logic |
| Safe method, real method, payload, secure flag | `Request::isMethodSafe()`, `getRealMethod()`, `getPayload()`, `isSecure()` | `http-foundation` `Request.php:1516`, `:1311`, `:1611`, `:1178` | `Request.php:1509`, `:1311`, `:1604`, `:1178` | none in behaviour |
| `XSRF-TOKEN` cookie, written and removed | `Cookie::create()`; `ResponseHeaderBag::setCookie()`, `removeCookie()` | `http-foundation` `Cookie.php:120`; `ResponseHeaderBag.php:162`, `:171` | `Cookie.php:120`; `ResponseHeaderBag.php:162`, `:171` | none |
| Cacheability tests for the response rule | `Response::isCacheable()`, `setPrivate()`, `isServerError()` | `http-foundation` `Response.php:546`, `:593`, `:1219` | `Response.php:545`, `:592`, `:1218` | none |
| The main request of the stack keys the stateless state | `RequestStack::getMainRequest()` | `http-foundation` `RequestStack.php:79` | `RequestStack.php:79` | none |
| Opt-out header read and removed by the session listener | `AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER`; `HeaderBag::remove()` | `http-kernel` `EventListener/AbstractSessionListener.php:41`, `:108-110`; `http-foundation` `HeaderBag.php:175` | same lines | none |
| A stateless token authenticator has no session CSRF | `AccessTokenAuthenticator::supports()` | `security-http` `Authenticator/AccessTokenAuthenticator.php:49-52` | same lines | none |

Moodle host references. The 5.3 tree keeps its code under `public/`; the paths below are relative to the code root.

| Fact | 4.5 | 5.3 |
|---|---|---|
| `sesskey()` makes the value on the first call when `$_SESSION['USER']` exists, and answers `false` without a session; `confirm_sesskey()` (reads `$_GET` and `$_POST`, honours `ignoresesskey`); `require_sesskey()` | `lib/sessionlib.php:36-47`, `:65-79`, `:83` | same lines |
| With `$CFG->reverseproxy` Moodle does not redirect a request that arrives on another host, so the `Host` header can be the internal one | `lib/setuplib.php:666-690` | `lib/setuplib.php:673-697` |
| `ignoresesskey` is set only for a validator user agent | `lib/setup.php:1060` | `lib/setup.php:1059` |
| https and proxy detection for cookies | `lib/weblib.php:218`, `:201`; `lib/sessionlib.php:99` | `lib/weblib.php:220`, `:203`; `lib/sessionlib.php:99` |
| Session cookie path | `lib/classes/session/manager.php:352-362` | `lib/classes/session/manager.php:475-485` |
| Web-service entries have no session cookie | `lib/setup.php:867-884` | `lib/setup.php:865-882` |

## Deliberate exceptions

- **The framework's token manager is not used on Moodle.** The framework mints its own token through `CsrfTokenManager` on the standalone target. Moodle already has one (`sesskey`) that formslib, `M.cfg.sesskey` and every core URL carry, and two tokens on one page is worse than one. The verifier port is how the framework accepts a host token.
- **403, not 419.** The framework answers 403 with the code `csrf_token_mismatch` on every target (FW-021), and the Moodle consumer UIs handle 403.
- **The sesskey travels in a JS-readable cookie.** It is not a new secret: Moodle already exposes the same value in page URLs, form fields and `M.cfg.sesskey`.
- **The token id is ignored.** `#[Csrf(id: ...)]` has no effect on Moodle beyond the opt-out, because the sesskey is one value per session. The conformance kit declares it with `honoursTokenId()` false.
- **`$USER->ignoresesskey` is not honoured.** Moodle sets it for a validator user agent. A check that a header can switch off is not a check.
- **The opt-out header is removed on a route that shares the token.** FW-021 honours `Symfony-Session-NoAutoCacheControl`. On Moodle the token is already in the body when the response listeners run, so honouring the header would leave a `public` response that carries the sesskey. The adapter removes the header there and the route that needs it opts out of the token.
- **The method override is not trusted.** Moodle's `confirm_sesskey()` has no notion of a method. The framework rule (a request is safe only when its real method is safe) is stricter, and it is the one applied.
- **Moodle's parameter-only transport is widened.** Headers and JSON bodies carry the token because Inertia clients send them. The widening adds sources and never removes `sesskey` from the query or the form.

## Tests that prove it

All tests are under `tests/` of middag-io/moodle.

| Clause | Test | State |
|---|---|---|
| 1 The verifier is bound on the framework port and the controller bases verify nothing | tests/Runtime/MoodleBootstrapAccessWiringTest (configureBindsAuthenticatorCheckerVerifierAndRequireLogin) | coded |
| 1 The controller bases have no `$requireSesskey`, `setRequireSesskey()` or `verifyCsrf()` | tests/Http/Contract/MoodleControllerInterfaceTest (theControllerContractHasNoAccessFlags) | coded |
| 2 Safe methods are exempt; a POST overridden to a safe method is checked | tests/Http/Security/MoodleSesskeyVerifierTest (safeMethodsAreExemptAndAnOverriddenPostIsNot) | coded |
| 3 The token is read from both headers, `_token`, and `sesskey` in the payload and the query; any valid candidate wins | tests/Http/Security/MoodleSesskeyVerifierTest (candidatesAndConstantTimeComparison) | coded |
| 3 An automatic `X-XSRF-TOKEN` does not hide a correct `sesskey` field | tests/Http/Security/MoodleSesskeyVerifierTest (anAutomaticXsrfHeaderDoesNotMaskTheSesskeyField) | coded |
| 4 The comparison is constant time; an empty candidate and an empty sesskey never validate | tests/Http/Security/MoodleSesskeyVerifierTest (candidatesAndConstantTimeComparison) | coded |
| 4 A visitor who is not logged in validates with the sesskey of their session; an entry without a session never validates | tests/Http/Security/MoodleSesskeyVerifierTest (anAnonymousSessionValidatesWithItsSesskey, anEntryWithoutASessionNeverValidates) | coded |
| 4 `$USER->ignoresesskey` is not honoured | tests/Http/Security/MoodleSesskeyVerifierTest (ignoresesskeyIsNotHonoured) | coded |
| 5 A cross-site request with a valid sesskey is refused | tests/Http/Security/MoodleSesskeyVerifierTest (aCrossSiteRequestWithAValidSesskeyIsRefused) | coded |
| 5 A same-origin request without a token is refused | tests/Http/Security/MoodleSesskeyVerifierTest (aSameOriginRequestWithoutATokenIsRefused) | coded |
| 5 A same-origin POST behind a reverse proxy is accepted, because the request origin is that of `wwwroot` | tests/Http/Security/MoodleSesskeyVerifierTest (aSameOriginPostBehindAReverseProxyIsAccepted) | coded |
| 6 A refusal is 403 with `error = csrf_token_mismatch` in JSON, Inertia and browser formats | tests/Http/Security/AccessThroughKernelTest (aRefusedSesskeyIs403CsrfTokenMismatch) | coded |
| 6 A page request keeps Moodle's `invalidsesskey` text in the body of the 403 | tests/Http/Security/AccessThroughKernelTest (aRefusedPageRequestKeepsTheInvalidsesskeyText) | coded |
| 6 A forged mutation that returns through a redirect is refused before the action | tests/Http/Security/AccessThroughKernelTest (aRedirectingMutationIsCheckedBeforeTheAction) | coded |
| 7 A public route needs the sesskey for a POST unless it opts out | tests/Http/Security/AccessThroughKernelTest (aPublicRoutePostNeedsTheSesskeyUnlessOptedOut) | coded |
| 7 A session request with a junk `Authorization` header is not exempt | tests/Http/Security/MoodleWebServiceEntryTest (aSessionRequestIgnoresAnAuthorizationHeader) | coded |
| 8 A stateless POST passes without a token and the verifier reads no sesskey | tests/Http/Security/MoodleSesskeyVerifierTest (aStatelessRequestNeedsNoSesskey) | coded |
| 8 Only an accepted token makes the request stateless | tests/Http/Security/MoodleWebServiceEntryTest (onlyAnAcceptedTokenMakesTheRequestStateless) | coded |
| 8 A preset attribute on a public route does not skip the sesskey | tests/Http/Security/MoodleWebServiceEntryTest (aPresetAttributeOnAPublicRouteDoesNotSkipTheSesskey) | coded |
| 8 A second `check()` for the same `Request` keeps the stateless state | tests/Http/Security/MoodleWebServiceEntryTest (aSecondCheckKeepsTheStatelessState) | coded |
| 8 A sub-request has the state of its main request, and the state is keyed by the main request of the `RequestStack`; an empty stack throws `LogicException` | tests/Http/Security/MoodleWebServiceEntryTest (aSubRequestSharesTheMainRequestState, anEmptyRequestStackThrows) | coded |
| 8 The stateless hook runs only with the host session closed and accepts a token request from any origin; with an ambient credential the origin check runs first; otherwise the token decides | tests/Http/Security/MoodleSesskeyVerifierTest (theStatelessHookRunsOnlyWithTheSessionClosedAndAmbientCredentialsPassTheOriginCheckFirst, aRequestThatIsNotStatelessGetsNullFromTheHookAndTheTokenDecides) | coded |
| 8 A stateless request without the capability gets 403 | tests/Http/Security/AccessThroughKernelTest (aStatelessRequestStillGetsTheCapabilityCheck) | coded |
| 9 The opt-out of the decided action exempts a callback | tests/Runtime/KernelDecideForActionTest (theCsrfOptOutOfTheDecidedActionExemptsTheCallback) | coded |
| 9 The opt-out of the main request's route does not carry to a callback | tests/Runtime/KernelDecideForActionTest (theOptOutOfTheMainRequestDoesNotCarryToACallback) | coded |
| 10 The prop is `csrfToken` and the cookie carries the same sesskey | tests/Http/Inertia/InertiaSharedPropsTest (theCsrfPropIsCsrfToken) | coded |
| 10 An Inertia visit satisfies the gate with the echoed cookie | tests/Http/Security/XsrfCookieTest (theEchoedCookieSatisfiesTheGate) | coded |
| 11 `Secure` follows `wwwroot` and `sslproxy` | tests/Http/Security/XsrfCookieTest (secureFollowsWwwrootAndSslproxy) | coded |
| 11 Path, `SameSite=Lax` and no `HttpOnly` | tests/Http/Security/XsrfCookieTest (pathSameSiteAndHttpOnly) | coded |
| 11 No cookie on a 5xx response or without a sesskey, and the request attribute `_middag_csrf_token` is never removed | tests/Http/Security/XsrfCookieTest (noCookieOnServerErrorOrWithoutSesskey) | coded |
| 11 A `public` or `s-maxage` response that shares the token leaves `private`; a route with `#[Csrf(disabled: true)]` shares no token and writes no cookie | tests/Http/Security/XsrfCookieTest (aPublicResponseThatSharesTheTokenLeavesPrivate) | coded |
| 11 The opt-out header on a route that shares the token is removed, the response leaves `private` and the cookie stays | tests/Http/Security/XsrfCookieTest (theOptOutHeaderIsRemovedOnATokenRouteAndTheResponseLeavesPrivate) | coded |
| 11 A response that embeds the token and used no `Session` is `private` | tests/Http/Security/XsrfCookieTest (aResponseWithTheTokenIsPrivate) | coded |
| 1 Two plugins on one site: each verifies with its own authenticator and container, and both accept the one Moodle sesskey; neither reads the other's stateless state | tests/Integration/TwoPluginsOneProcessTest (theSesskeyIsSharedAndEachPluginVerifiesWithItsOwnAuthenticator) | coded |
| Deliberate exception, the token id is ignored: the component name that framework 2.0.0-rc.15 uses as the default id validates the same sesskey | tests/Http/Security/MoodleSesskeyVerifierTest (theTokenIdDoesNotChangeTheSesskeyCheck) | coded |
| The framework verifier kit passes on the Moodle verifier, with `honoursTokenId()` false | tests/Conformance/MoodleCsrfTokenVerifierConformanceTest | coded |
| 4 A form the library renders through `MformRenderer` on a served page is built by Moodle's formslib and carries the session's sesskey, with the field's value and error | tests/Integration/MformPageTest (theRendererBuildsAMoodleFormOnAServedPage) | coded |

## Consumer impact

**middag-io/moodle consumers (plugins)**

- Every session-authenticated `POST`, `PUT`, `PATCH` and `DELETE` that reaches a route needs a token. A client that sends none gets 403 with `csrf_token_mismatch` until it sends the sesskey. A client that calls routes from plain `fetch` call sites, or from its own HTTP client instance, needs an interceptor that adds the token from the `XSRF-TOKEN` cookie or the `csrfToken` prop.
- The shared prop is `csrfToken`.
- A webhook receiver or a token endpoint declares `#[Auth(login: false)]` and `#[Csrf(disabled: true)]` in the concrete controller. An opt-out on a base class or in a trait does not carry to its descendants.
- A request authenticated by a web-service token needs no sesskey and still needs the capability. From framework 2.0.0-rc.15 it is accepted from any origin, unless it also carries HTTP Basic or a credential the server filled in.
- A route that shares the token cannot be made `public` by the opt-out header: the adapter removes the header there. A route that a shared cache serves declares `#[Csrf(disabled: true)]`.
- With two plugins on one site, each plugin verifies with its own verifier and the same Moodle sesskey, so a client holds one token for the site.
- A visitor who is not logged in has a sesskey, so a public form posts it like any other form. A route that a shared cache serves declares `#[Csrf(disabled: true)]`; it shares no token.

**The Moodle boilerplate**

- Its client sends the token the way the shipped Inertia setup does, and every webhook route of the example carries the opt-out with a test that proves it. It keeps no session or token class of its own.

**The demo's Moodle shell**

- The shell's end-to-end suite posts a forged request to a Moodle route and expects 403 with `csrf_token_mismatch`, the same expectation as on the other targets.

## Amendments

- **2026-12-07.** Item 8: with framework 2.0.0-rc.15 the stateless hook runs before the origin check when the request carries no ambient credential. A browser client that sends a cross-site `Origin` with a token the plugin's services accept is no longer refused; a request with HTTP Basic, a credential the server filled in (also after an internal redirect) or a verified TLS client certificate still goes through the origin check first.
