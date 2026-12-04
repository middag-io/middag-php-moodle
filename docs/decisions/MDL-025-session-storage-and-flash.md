---
title: 'Session storage and flash: the Symfony Session over a host-owned Moodle session'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [moodle, http, security, session]
deciders: [leadership]
decision: 'The Moodle session is the Symfony HostSession over MoodleSessionStorage, a PhpBridgeSessionStorage that never changes the session id, never closes or restarts the Moodle session and fails loud when it is closed; the kernel attaches it with Request::setSession(); flash is the Symfony FlashBag, with Moodle''s own notification queue merged into the flash prop as one list per level; a response that used the session leaves with private, must-revalidate, max-age=0 and exactly one such Cache-Control header leaves PHP through the emitter.'
related: ['middag-php-framework:FW-001', 'middag-php-framework:FW-015', 'middag-php-framework:FW-016', 'middag-php-framework:FW-020', 'middag-php-framework:FW-021', 'middag-php-framework:FW-022', 'middag-php-framework:FW-024', MDL-022, MDL-023, MDL-024, MDL-026]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-025: Session storage and flash: the Symfony Session over a host-owned Moodle session

## Context

A Moodle request runs inside a session that Moodle opened before any plugin code runs and that Moodle closes. `\core\session\manager` owns the session id, the save handler, the lock, the regeneration at login and the close. Its own documentation forbids `session_start()`, `session_write_close()` and `session_destroy()` outside it. The library is a guest in that session.

The framework fixes the session as the Symfony `Session` over a storage the host supplies, and defines the host contract (`HostSessionStorage`, `HostSession`, `HostSessionInactiveException`, `HostSessionOwnedException`, FW-021). This ADR says how the Moodle adapter fills that contract and what the Moodle developer sees. Several framework-based products can serve one site and each boots its own kernel (FW-016), so each has its own `Session` over the one Moodle session; this record says which part is per product and which part is the site's.

Five properties of the Symfony code are unsafe on a Moodle request when used as they come:

- **The session id belongs to Moodle.** `PhpBridgeSessionStorage` inherits `regenerate()` from `NativeSessionStorage`. `Session::invalidate()` and `Session::migrate()` call it. Moodle stores the session id in its own session table and regenerates it only inside its session manager (`login_user()`, `terminate_current()` and the checks in `start_session()`). An id changed behind the manager leaves a table row that points to nothing.
- **A closed session drops writes without a sound.** `PhpBridgeSessionStorage::start()` only binds the bags to `$_SESSION`. It does not check that the host session is still open. After `\core\session\manager::write_close()` a flash message or an attribute is written to an array that is never saved.
- **The constructor can replace Moodle's save handler.** `PhpBridgeSessionStorage` passes its handler argument to `setSaveHandler()`, which calls `session_set_save_handler()` when headers are not sent and no session is active. After Moodle closed the session, or in a request that never had one, the first lazy build of the storage would install a PHP file handler over the handler Moodle chose (database, Redis or file).
- **Two notification queues.** Moodle already queues one-shot messages in `\core\notification` (`$SESSION->notifications`). Moodle keeps them across its own session replacement. A second, unrelated queue in the Symfony `FlashBag` gives the developer two places to look and two places to render.
- **Cache headers.** Moodle sends its own `Cache-Control` (`private, pre-check=0, post-check=0, max-age=0` from `send_headers()`, or `no-store` variants). The host emitter replaces the first value of each header (FW-001). A response that carries session data must still reach the browser as private after that replacement.

## Decision

### Storage

- **`MoodleSessionStorage`** (`@api`, `final`, under `src/Http/Session`) extends `Symfony\Component\HttpFoundation\Session\Storage\PhpBridgeSessionStorage` and implements the framework's `HostSessionStorage` (FW-021). `MoodleBootstrap::configure()` binds it, one per product, over the component context the bootstrap was built with; a consumer does not build it.
  - It is the only place in `middag-io/moodle` that names `PhpBridgeSessionStorage`. The framework never builds one (FW-021).
  - `supportsRegenerate()` returns `false`. `supportsSave()` returns `false`.
- **`hostSessionActive()`** answers from Moodle, not from the storage's own state:
  - On a Moodle line that has `\core\session\manager::is_session_active()` (5.3) it returns that value.
  - On a line that does not (4.5), it returns `session_status() === PHP_SESSION_ACTIVE`. Moodle's manager starts and ends the PHP session only through its own `start()` and `write_close()`, so the two answers agree.
  - It is `false` in a CLI script, in a web-service entry and on any entry that defines `NO_MOODLE_COOKIES`, because Moodle starts no session there. It is `false` after `\core\session\manager::write_close()`.
- **Fail loud, never lose a write.** `start()` and `getBag()` throw `HostSessionInactiveException` when `hostSessionActive()` is `false`. A flash message or an attribute written after the host closed the session is an exception at the call site.
- **The id is Moodle's.** `regenerate()` throws `HostSessionOwnedException`. Because `HostSession` checks `supportsRegenerate()` first, `HostSession::invalidate()` and `HostSession::migrate()` throw the same exception before they clear or touch the storage (FW-021). `setId()` and `setName()` throw `HostSessionOwnedException` in every state: the base `AbstractProxy::setId()` would call `session_id($id)` when the session is not active, which is the primitive of session fixation. No path of the library changes the session id. Only `\core\session\manager` (`login_user()`, `terminate_current()`) does.
- **The storage keeps no copy of the id.** `getId()` reads `session_id()` at the time of the call, so an id that Moodle regenerates during the request is the id the storage reports.
- **No lifecycle calls.** The library never calls `session_start()`, `session_write_close()`, `session_regenerate_id()`, `session_destroy()`, `session_id()` with an argument or `session_set_save_handler()`.
  - `save()` does nothing. Moodle writes and closes the session at the end of the request.
  - Constructing the storage never calls `session_set_save_handler()`, whatever the session state is. The storage replaces the base `setSaveHandler()` so the bridge constructor cannot install a handler over Moodle's.
- **Where the data lives, per product.** The bags are bound to `$_SESSION` under keys of the product, `_middag_<component>_attributes` and `_middag_<component>_flashes` (FW-021), and the metadata bag under `_middag_<component>_meta`, next to Moodle's `SESSION` and `USER`. The storage passes that key to the constructor of each bag. One product's flash messages, flashed validation errors and intended URL are therefore never read or consumed by another product on the site. The library reads and writes no `$_SESSION['SESSION']` and no `$_SESSION['USER']` key through the bags.
- **What stays the site's.** The sesskey and Moodle's own notification queue (`$SESSION->notifications`) belong to the site and the user, and every product sees the same values by design (FW-016).

### Session and kernel

- **One `Session` service per product.** `MoodleBootstrap::configure()` defines it in the product's container as a `HostSession` over `MoodleSessionStorage` with the Symfony `FlashBag` (FW-021). The service is built lazily. A task, a CLI command or a web-service request that never reads the session builds no storage.
- **The kernel calls `Request::setSession()` when the host session is active.** The Moodle kernel registers `RequestSessionListener` (`kernel.request`, 128), `FlashShareListener` (`kernel.request`, 120) and `SessionCacheControlListener` (`kernel.response`, -1000) from FW-021. A request that already has a session keeps it, so the kernel's `handleRequest(Request)` honours a session its caller set. `$request->getSession()` works in a controller, a listener and a gate.
- **No save listener.** The Moodle kernel does not register `SaveSessionListener` and needs no save listener of its own: the host owns the write and the close (FW-021). `MoodleSessionStorage` does not persist on `save()`; the bags live in `$_SESSION`, which Moodle writes when it closes the session, so what a sub-request of a product wrote persists like what the main request wrote. `RequestSessionListener` attaches the product's `Session` on every request type, sub-requests included (FW-021).
- **Stateless entries touch no session.** A request that carries a web-service token, a CLI run and a scheduled task do not start, read or write the session. On an entry where `hostSessionActive()` is `false` the Moodle kernel does not attach the session: the request-session step skips `Request::setSession()`, so `hasSession()` and `hasPreviousSession()` are `false` whatever cookie the client sends. A client that sends the default PHP session cookie name to a token entry therefore makes `FlashShareListener` read nothing and does not turn the response into a 500. The notification merge below runs only when `hostSessionActive()` is `true`. Which entry is a web-service entry is decided by the access area (MDL-024); this ADR requires only that the session is never opened for it.

### Flash

- **The Symfony `FlashBag` is the flash.** `add()` appends: two messages of one level in one request are two messages. `all()` and `get()` read and clear. The adapter has no flash class of its own, and `AbstractController::flash()` (FW-022) writes to that bag through the request's session.
- **The `flash` prop is a list per level.** `FlashMessages::fromArray()` takes the `FlashBag::all()` shape: the four level keys `success`, `error`, `info`, `warning`, each a list of strings.
- **One queue for the Moodle developer.** The adapter's flash share step (`@internal`) merges the messages of `\core\notification::fetch()` into the `flash` prop when the prop is resolved:
  - Mapping by `get_message_type()`: `success` to `success`, `error` to `error`, `info` to `info`, `warning` to `warning`. Any other value maps to `info`. An empty type is already `error` in Moodle's notification object.
  - Order inside a level: the `FlashBag` messages first, then the Moodle ones, each in queue order.
  - The queue is the site's, not the product's: every product on the site merges the same queue into its own `flash` prop, and the product whose page resolves the prop first drains it.
  - The merge runs only when `hostSessionActive()` is `true`. It drains Moodle's queue (`fetch()` clears it) only when the `flash` prop is resolved, so a response that does not resolve the prop (a redirect, a JSON error, a response that excludes `flash`) leaves both queues for the next page.
  - A plugin controller that calls `\core\notification::add()` and a plugin controller that calls `flash()` produce the same entry in the page. The merge is one-way: a `flash()` message does not appear in Moodle's own header.
- **The message is data, not markup.** Moodle notices can carry HTML for Moodle's renderer. The adapter passes the string unchanged in the JSON prop and marks nothing as safe. The client renders flash text as text (FW-006, UI package).
- **Validation errors are not in the flash.** They are the framework's `FlashedErrors` attribute (FW-021). The adapter reads and writes no validation state of its own.
- **`AutoExpireFlashBag`** is Symfony's choice for messages that live exactly one request whether read or not. The composition option `flashBag` of FW-021 accepts it on Moodle. The default stays `FlashBag`.

### Cache-Control

- **A response that used the session is private.** `SessionCacheControlListener` (FW-021) acts on a Moodle response when the session was used (`getUsageIndex() > 0`) or when the request carries `_middag_csrf_token`. The response then carries the directives `private`, `must-revalidate` and `max-age=0`, and an `Expires` of now. The `max-age` is `0` also when the response had a longer one. The order of the directives is not part of the rule.
- **Also after the emitter.** The Moodle emitter replaces the first value of each header and appends the rest (MDL-023, FW-001). The rule is checked on the emitted response, not on the `Response` object: exactly one `Cache-Control` header leaves PHP and it carries the three directives. The value Moodle queued earlier (`send_headers()`, or a maintenance response) is replaced by it, not repeated beside it, except that a `no-store` Moodle queued is kept in the value that goes out (MDL-023): the emitter never weakens it.
- **Opt-out.** The `Symfony-Session-NoAutoCacheControl` header of FW-021 is honoured and always removed, except on a route that shares the CSRF token: there the adapter removes it before the listener runs, so the response leaves `private` (MDL-022).

### What this record needs from the framework

- `RequestSessionListener` (FW-021) does not call `Request::setSession()` when the `HostSessionStorage` it was given answers `hostSessionActive()` false. The `HostSessionStorage` contract carries `hostSessionActive()`, and a listener that attaches the session without asking would make the forged-cookie case above a 500.
- `FlashShareListener` reads the flash only when `$request->hasPreviousSession()` is true (FW-021), the check that the skipped `setSession()` turns into `false`.
- The framework composition builds the attribute and flash bags with storage keys of the product on a host (FW-021, FW-016), and the Moodle storage passes the metadata key the same way, so `FlashedErrors` and the intended-URL store write inside the product's attribute bag.

## Symfony reference

| Concern | Package and file | 7.4 (v7.4.25) | 8.1 (v8.1.13) |
|---|---|---|---|
| Bridge storage: class, `start()` only loads the bags, `clear()` clears bags only | `symfony/http-foundation Session/Storage/PhpBridgeSessionStorage.php` | `:21`, `:33-42`, `:44-54` | `:21`, `:33-42`, `:44-54` |
| Bridge constructor passes the handler to `setSaveHandler()` | same file | `:23-31` | `:23-31` |
| `setSaveHandler()` calls `session_set_save_handler()` unless headers are sent or a session is active | `Session/Storage/NativeSessionStorage.php` | `:369-385` (call `:384`) | `:350-366` (call `:365`) |
| `saveHandler` property, `getId()` through `session_id()` | `NativeSessionStorage.php`, `Session/Storage/Proxy/AbstractProxy.php` | `NativeSessionStorage.php:37`, `AbstractProxy.php:58-61` | `NativeSessionStorage.php:37`, `AbstractProxy.php:58-61` |
| `regenerate()` | `Session/Storage/NativeSessionStorage.php` | `:192` | `:179` |
| `setId()` and `setName()` reach `AbstractProxy::setId()`, which calls `session_id($id)` when the session is not active | `NativeSessionStorage.php`, `Session/Storage/Proxy/AbstractProxy.php` | `NativeSessionStorage.php:177`, `:187`; `AbstractProxy.php:68-75` | `NativeSessionStorage.php:164`, `:174`; `AbstractProxy.php:68-75` |
| `loadSession()` binds the bags to `$_SESSION` | same file | `:396` | `:377` |
| `Session::invalidate()` clears, then migrates; `migrate()` calls `regenerate()` | `Session/Session.php` | `:145-155` | `:145-155` |
| `Session::getUsageIndex()`, `getFlashBag()` | same file | `:120`, `:209` | `:120`, `:209` |
| Bag storage keys are constructor arguments with these defaults | `Session/Attribute/AttributeBag.php`, `Session/Flash/FlashBag.php`, `Session/Storage/MetadataBag.php` | `:28-29`, `:27-28`, `:39-40` | `:28-29`, `:27-28`, `:39-40` |
| `FlashBag::add()` appends; `get()` and `all()` clear | `Session/Flash/FlashBag.php` | `:47`, `:62`, `:75` | `:47`, `:62`, `:75` |
| `AutoExpireFlashBag`: new messages move to display on the next request and expire | `Session/Flash/AutoExpireFlashBag.php` | `:19`, `:42-50`, `:53` | `:19`, `:42-50`, `:53` |
| `Request::hasPreviousSession()`, `hasSession()`, `setSession()` | `symfony/http-foundation Request.php` | `:817`, `:832`, `:837` | `:817`, `:832`, `:837` |
| Opt-out header read and removed; private plus `max-age` plus `must-revalidate` when the session was used | `symfony/http-kernel EventListener/AbstractSessionListener.php` | `:41`, `:108-110`, `:211-213` | `:41`, `:108-110`, `:211-213` |

| Moodle host fact | File | 4.5 | 5.3 |
|---|---|---|---|
| Manager forbids `session_start()`, `session_write_close()`, `session_destroy()` outside it | `lib/classes/session/manager.php` | `:25-31` | `:25-31` |
| `start()`; empty session (no active flag) for CLI and `NO_MOODLE_COOKIES`; `start_session()` sets the active flag | same file | `:100`, `:113-117`, `:165` | `:103`, `:118-122`, `:267` |
| `is_session_active()` | same file | absent | `:151` |
| `NO_MOODLE_COOKIES` defined for CLI and web-service entries; `\core\session\manager::start()` called | `lib/setup.php` | `:868`, `:872`, `:907` | `:866`, `:870`, `:905` |
| `$_SESSION['USER']` and `$_SESSION['SESSION']` | `lib/classes/session/manager.php` | `:185-187` | `:287-289` |
| `write_close()` closes the handler and clears the active flag | same file | `:687`, `:731-745` | `:811`, `:855-869` |
| `login_user()` regenerates the id | same file | `:630-637` | `:754-761` |
| `terminate_current()` regenerates the id, resets the session, closes it | same file | `:652`, `:675-680` | `:776`, `:799-804` |
| `init_empty_session()` keeps `$SESSION->notifications` across the reset, then replaces `$_SESSION` | same file | `:282`, `:285-299`, `:309` | `:405`, `:408-422`, `:432` |
| `\core\notification::add()` writes `$SESSION->notifications`; `fetch()` reads and clears | `lib/classes/notification.php` | `:58`, `:94`, `:150-162` | `:58`, `:94`, `:150-162` |
| Notification type constants; empty type becomes `error`; `get_message()`, `get_message_type()` | `lib/classes/output/notification.php` | `:40-55`, `:111-113`, `:165`, `:174` | `:40-55`, `:111-113`, `:165`, `:174` |
| `sesskey()` reads `$_SESSION['USER']->sesskey` | `lib/sessionlib.php` | `:36` | `:36` |
| `send_headers()` sends `Cache-Control` | `lib/weblib.php` | `:1567`, `:1572` | `:1639`, `:1644` |
| Maintenance response sends `Cache-Control: no-store` | `lib/setup.php` | `:363` | `:364` |

## Deliberate exceptions

- **A session id that Moodle owns (host exception).** Symfony lets the application rotate the id at login. On Moodle the rotation is Moodle's, so `regenerate()`, `migrate()`, `invalidate()`, `setId()` and `setName()` throw. A product that wants a fresh session after a privilege change calls Moodle's own API; the CSRF token (the sesskey) rotates with Moodle's session, not with the library (MDL-022).
- **No `save()` and no listener that saves (host exception).** Symfony's session listener saves the session on the response. Moodle writes and closes it at the end of the request, so the library does not.
- **The storage never reaches the save handler (host exception).** The base class would call `session_set_save_handler()` from its constructor. The storage does not, because the handler belongs to Moodle.
- **The flash does not survive a Moodle session reset.** `init_empty_session()` keeps `$SESSION->notifications` across a reset and drops everything else. The Symfony bags live in `$_SESSION` and are dropped with it. A message that must survive a logout in the same request is added with `\core\notification::add()`; the merge shows it on the next page. After `terminate_current()` closes the session, `FlashBag` writes throw `HostSessionInactiveException`.
- **A second queue is merged, not removed.** Moodle's notification queue stays Moodle's. The adapter only reads it into the prop, so a Moodle page and a SPA page both work during a mixed request flow.
- **`max-age` is `0` also when the response asked for more.** The framework takes the stricter value (FW-021). A route that needs a cacheable response with session data sets the opt-out header and owns the consequences.
- **The bags are per product, the sesskey and the notification queue are not.** Each product builds its own `HostSession` over the one Moodle session, with bag keys built from its component name, so a flash message of one product is never read by another. The sesskey (MDL-022) and `\core\notification` are Moodle's, one per site and user, and both products see the same values: a notice that one product adds with `\core\notification::add()` reaches the next page of whichever product renders first.

## Tests that prove it

| Clause | Test (under `tests/` of middag-io/moodle) | State |
|---|---|---|
| The storage extends `PhpBridgeSessionStorage`, implements `HostSessionStorage`, answers `supportsRegenerate()` and `supportsSave()` false; it is the only class naming the bridge | `Http/Session/MoodleSessionStorageTest` (`itExtendsTheBridgeAndImplementsTheHostContract`), `Architecture/SessionStorageOwnershipTest` | planned |
| `hostSessionActive()` follows Moodle on 5.3 (`is_session_active()`) and on 4.5 (`session_status()`); false for CLI, web-service entry, `NO_MOODLE_COOKIES` and after `write_close()` | `Http/Session/MoodleSessionStorageHostStateTest` | planned |
| `start()` and `getBag()` throw `HostSessionInactiveException` after `\core\session\manager::write_close()`; a write while the session is open reaches `$_SESSION` | `Http/Session/MoodleSessionStorageTest` (`startFailsLoudAfterWriteClose`) | planned |
| `regenerate()`, `HostSession::invalidate()` and `HostSession::migrate()` throw `HostSessionOwnedException` before any bag is cleared; `setId()` and `setName()` throw in every state; the session id is unchanged | `Http/Session/MoodleSessionStorageTest` (`theSessionIdIsNeverChanged`) | planned |
| `getId()` follows an id that `\core\session\manager::login_user()` regenerated during the request | `Http/Session/MoodleSessionStorageTest` (`getIdFollowsMoodleRegeneration`) | planned |
| The library calls none of `session_start`, `session_write_close`, `session_regenerate_id`, `session_destroy`, `session_set_save_handler`, and no `session_id()` with an argument | `Architecture/NoSessionLifecycleCallsTest` | planned |
| Constructing the storage with the session open, closed or absent leaves the save handler untouched | `Http/Session/MoodleSessionStorageTest` (`constructionKeepsMoodlesSaveHandler`) | planned |
| `save()` does nothing and the bags reach Moodle's store through Moodle's own close | `Http/Session/MoodleSessionStorageTest` (`saveIsEmptyAndMoodleWrites`), conformance `Conformance/MoodleHostSessionStorageConformanceTest` | planned |
| The bags use the keys `_middag_<component>_attributes`, `_middag_<component>_flashes` and `_middag_<component>_meta` and read or write no `SESSION` or `USER` key | `Http/Session/MoodleSessionStorageTest` (`bagsDoNotTouchMoodleKeys`, `bagKeysCarryTheComponentName`) | planned |
| The product's container defines one `HostSession` over `MoodleSessionStorage` with the `FlashBag`, built lazily; a task and a CLI command build no storage | `Definition/MoodleSessionDefinitionTest` | planned |
| The kernel attaches the session with `setSession()` before the gate; a session the caller set is kept; `SaveSessionListener` is not registered | `Http/Session/MoodleKernelSessionTest` | planned |
| A web-service-token request, a CLI run and a scheduled task open no session, build no flash and add no session header | `Http/Session/StatelessEntryTouchesNoSessionTest` | planned |
| A forged session cookie on an entry with no host session does not attach a session, start one or throw | `Http/Session/StatelessEntryTouchesNoSessionTest` (`aForgedSessionCookieDoesNotStartOrThrow`) | planned |
| `FlashBag::add()` appends; the `flash` prop is a list per level with the four keys | `Http/Session/MoodleFlashTest` (`addAccumulatesAsAListPerLevel`) | planned |
| `\core\notification` messages merge into the `flash` prop and are mapped to `success`, `error`, `info`, `warning`; unknown type gives `info`; order is `FlashBag` first, then Moodle | `Http/Session/MoodleNotificationMergeTest` | planned |
| The merge drains Moodle's queue only when the prop is resolved; a redirect, a JSON error and a response that excludes `flash` leave both queues | `Http/Session/MoodleNotificationMergeTest` (`aResponseThatDoesNotResolveFlashLeavesTheQueues`) | planned |
| The merge does not run when the host session is closed | `Http/Session/MoodleNotificationMergeTest` (`noMergeWithoutAnActiveSession`) | planned |
| Notification text reaches the prop unchanged, as a JSON string; a message with `</script>` is escaped in the HTML of the first page load | `Http/Session/MoodleNotificationMergeTest` (`theMessageIsPassedAsData`) | planned |
| A message added with `\core\notification::add()` before a Moodle session reset survives it and reaches the next page; a `FlashBag` message does not | `Http/Session/MoodleFlashSessionResetTest` | planned |
| The `flashBag` option accepts `AutoExpireFlashBag`; its messages expire after one request, read or not | `Http/Session/MoodleFlashTest` (`autoExpireFlashBagExpiresAfterOneRequest`) | planned |
| A response that used the session leaves private, must-revalidate, max-age=0; the opt-out header is honoured and removed | `Http/Session/MoodleSessionCacheControlTest` | planned |
| After emission there is one `Cache-Control` header with the three directives, and the value Moodle queued from `send_headers()` is replaced; a `no-store` that Moodle queued stays in the value (child web process) | `Http/Session/MoodleSessionCacheControlEmittedTest` | planned |
| A response that embeds the sesskey token and used no `Session` is private | `Http/Session/MoodleSessionCacheControlTest` (`aSesskeyResponseIsPrivate`) | planned |
| Two products on one site keep separate bags: a flash, a flashed validation error and an intended URL written by one product are never read or consumed by the other; the sesskey and the `\core\notification` queue are the same for both | `Integration/TwoProductsOneProcessTest` (`aFlashOfOneProductIsNeverReadByTheOther`, `theNotificationQueueAndTheSesskeyAreSiteWide`) | planned |
| Moodle session conformance: the storage runs the host session kit | `Conformance/MoodleHostSessionStorageConformanceTest` (extends `HostSessionStorageConformanceTestCase`) | planned |

## Consumer impact

- **middag-io/moodle consumers (products):**
  - read the session through `$request->getSession()` or an injected `Session`; flash with `flash()` or the `FlashBag`; `\core\notification::add()` calls reach the same `flash` prop with no change;
  - the Symfony `Session`, `FlashBag` and `AutoExpireFlashBag` types are the session API; the library has no session interface or flash class of its own; `regenerate()`, `migrate()` and `invalidate()` throw, and a rotation after a privilege change goes through Moodle;
  - write to the session before the Moodle session is closed; a write after `\core\session\manager::write_close()` throws `HostSessionInactiveException`;
  - a route that must be cacheable with session data sets the opt-out header, unless it shares the CSRF token (MDL-022);
  - with two products on one site, each product's flash, flashed errors and intended URL are its own, and the sesskey and Moodle's notification queue are shared.
- **The Moodle boilerplate:**
  - uses the adapter's `Session` service and has no session class or flash handling of its own;
  - its pages show Moodle notices and flash messages from the one `flash` prop.
- **The demo's Moodle shell:**
  - shows the `flash` prop fed from both queues on a page that calls `\core\notification::add()` and a controller that calls `flash()`;
  - checks the emitted `Cache-Control` of an authenticated page.
