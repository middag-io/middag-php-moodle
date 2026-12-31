# middag-io/moodle

[![License: Apache 2.0](https://img.shields.io/badge/License-Apache_2.0-blue.svg)](https://opensource.org/licenses/Apache-2.0)

MIDDAG Moodle adapter — platform bindings, ACL layer, and Moodle-specific
implementations of the [`middag-io/framework`](https://github.com/middag-io/middag-php-framework)
contracts.

> **License:** Apache-2.0.

## What this package is

`middag-io/moodle` is the Moodle host adapter for `middag-io/framework`. It
provides the Moodle-side implementations of the framework's adapter contracts —
bootstrap, config resolution, signal dispatch, command bus, user context — plus
Moodle API wrappers (`Support/`), entities, DTOs, settings types, and HTTP /
Inertia infrastructure.

It binds the framework to a Moodle site. A Moodle plugin provides the
composition root that wires it in; any `local_*` or `mod_*` plugin can play that
role.

### One kernel per plugin

Each plugin built on the adapter is a plugin with its own kernel. The plugin
declares `final class Kernel extends \Middag\Moodle\Runtime\Kernel`, names its
component, its facade base, its Model base and its composition root, and every
entry point (`index.php`, `lib.php` callbacks, tasks, the privacy provider)
calls a static method of that class. The base kernel keeps one instance per
plugin class, so two framework-based plugins on one site never share a
container, a facade slot, a Model slot or a component identity, and a static
call on the base class throws.

- Services are private by default. Code outside the container reads only the
  ids tagged `middag.host_entry` and the facade accessors, which the
  framework's `HostVisibilityPass` makes public.
- The composition root builds the container with `Middag\Moodle\Runtime\MoodleBootstrap`
  and lets `Middag\Moodle\Runtime\MoodleContainerCache` dump it under
  `$CFG->localcachedir`, keyed by the component, the plugin version on disk,
  the environment and the debug flag.
- A boot failure throws `Middag\Moodle\Exception\KernelBootException` and is remembered for
  the process. Interface callbacks and event observers wrap their body in
  `Middag\Moodle\Runtime\HostCallback`, which logs one critical line and returns the neutral
  value; every other callback lets the exception propagate. A page of the plugin answers 503.
- `Kernel::resetAll()` is for tests only and throws outside PHPUnit and Behat.

### Two plugins on one site

Two framework-based plugins work in the same Moodle request on one
condition: both ship the same versions of the `middag-io/*` libraries and the
same minor of every `symfony/*` package. Classes are not prefixed, so a
class name loads once per process, from the plugin whose autoloader answers
first. The kernel checks the condition at its first boot: the framework's
library version guard compares the plugin's `vendor/` (or, for a Composer
install at the Moodle root, the root `vendor/`) with the other plugins'
(`symfony/*` by minor, `X.Y`, and `middag-io/*` by version), logs a difference, and the
plugin's status check (`Middag\Moodle\Runtime\MoodleLibraryVersionCheck`, returned
from `<component>_status_checks()`) reports it to administrators in Moodle's
status report. Namespace-prefix isolation and a shared runtime plugin are not
part of 2.0.0.

### What it does not include

- No plugin features, business rules, or governed domain capabilities.
- No dependency on any non-OSS MIDDAG package — the adapter builds only on the
  OSS framework and the host platform. Importing any non-OSS MIDDAG namespace or
  package is forbidden and enforced by the adapter isolation guard test
  (`tests/AdapterPluginIsolationTest.php`, part of `composer test`).
- No bundled Moodle plugin. You wire the adapter into your own plugin.

## Requirements

| Item | Value |
|------|-------|
| PHP | `^8.3`: 8.3 to 8.6, within the PHP versions the Moodle version supports; `ext-json` |
| Symfony | `^7.4 \|\| ^8.1` for every Symfony component it requires (the contracts keep their own ranges): the library runs on Symfony 7.4 and 8.x; a consumer on PHP 8.3 resolves 7.4 |
| Sibling libraries | `middag-io/framework` `^2.0` and `middag-io/ui` `^2.0`; while `2.0` is a release candidate, `composer.json` requires the lowest candidate of each that this release needs |
| Moodle | 4.5 from 4.5.17, 5.1, 5.2 and 5.3, on the PHP versions of the table below; 4.5.17 is the lowest 4.5 release the integration job installs, and 4.5.0 to 4.5.16 are not tested |
| Database engines | PostgreSQL, MySQL and MariaDB, as supported by the Moodle version; SQL Server and Oracle are outside the range |

| Moodle | PHP 8.3 | PHP 8.4 |
|--------|---------|---------|
| 4.5 | supported, installed in CI | not supported (Moodle 4.5 runs up to PHP 8.3) |
| 5.1 | supported | supported, installed in CI |
| 5.2 | supported | supported, installed in CI |
| 5.3 | supported | supported, installed in CI |

"Supported" means the adapter targets that pair; "installed in CI" means the
[Engines workflow](.github/workflows/engines.yml) installs that Moodle on that
PHP. The unit suite also runs without Moodle on PHP 8.3, 8.4, 8.5 and 8.6
([`ci.yml`](.github/workflows/ci.yml)).

The `DbSupport` `sql*` helpers and the connection adapter are tested against
real databases: the [Engines workflow](.github/workflows/engines.yml) installs
Moodle 4.5, 5.1, 5.2 and 5.3 on PostgreSQL, MySQL and MariaDB, executes the SQL
of every helper and runs the connection adapter there (rows whose first column
repeats, an offset without a limit, `upsert()` through the framework query
builder, and the refusal of a `delete()` without conditions)
([`tests/Integration/Engine`](tests/Integration/Engine)).

What runs inside a real Moodle site and what is only static: the
integration suite ([`phpunit.integration.xml`](phpunit.integration.xml),
[`tests/Integration`](tests/Integration)) installs Moodle 4.5 on PHP 8.3 and
Moodle 5.3 on PHP 8.4 (PostgreSQL) with two fixture plugins and boots both
plugins in one process. It proves on the site: each plugin keeps its own
kernel, request, container, access gate, capability map (a capability granted
for one plugin does not open the other's page), CSRF verifier and routes; the outbound
HTTP client refuses `127.0.0.1` and `169.254.169.254` through Moodle's own
`curl_security_helper`; `cache.app` stores in the MUC area the plugin
declares. Everything else is proved by the unit suite against stubs of the
Moodle API, and by the architecture tests (`tests/Architecture`), which are
static.

The Moodle range follows upstream support and belongs to this adapter: adding a
Moodle version is a minor, and dropping one at the end of Moodle security
support is not a breaking change. Moodle 5.0 is outside the range; its stubs stay in the
PHPStan matrix while 4.5 is in range, with no support promise. Support starts at `2.0.0` (see [Versioning and
compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility)).

## Installation

```bash
composer require "middag-io/moodle:^2.0@RC"
```

While `2.0` is a release candidate, the `@RC` flag (or `"minimum-stability": "rc"`
in your `composer.json`) is needed, because the adapter and its sibling
libraries are published as release candidates. This pulls `middag-io/framework`
and `middag-io/ui` automatically.

> The `middag-io/*` packages are published on [Packagist](https://packagist.org/packages/middag-io/),
> so they resolve from the default Composer registry with no extra
> configuration. No manual `repositories` entry is required.

Moodle 4.5 runs up to PHP 8.3: resolve the `vendor/` you ship to it on PHP 8.3
([Moodle adapter reference](https://docs.middag.dev/framework/reference/adapters/moodle/)).

A plugin built on the adapter can be installed in either of Moodle's two modes:

- **ZIP**, with its own `vendor/` inside the plugin directory. The plugin's
  files load it (`require_once __DIR__ . '/vendor/autoload.php'`).
- **Composer at the Moodle root** (Moodle 5.2 and newer), with no `vendor/` in
  the plugin: Moodle registers the root autoloader before any plugin file
  runs. Load the plugin's own autoloader only when the file exists
  (`if (is_file(__DIR__ . '/vendor/autoload.php')) { require_once ...; }`), so
  the same plugin code works in both modes.

The library version guard compares the vendor directory that serves the
plugin: its own `vendor/` from a ZIP, or the root `vendor/` of a Composer
install. Each plugin keeps its own kernel and container in both modes.

## Wiring it into a host plugin

- **Hookfile name.** `MoodleHookfileLoader` looks for `middaglib_hooks.php` in
  `local/`, in the active theme and, only when the site turns it on, in the
  dataroot: a file of code there is off until the setting `dataroot_hookfiles` of
  the plugin is `1`. A host that uses another
  name for these site-level files passes it to the loader; a file under any
  other name is skipped without a report. Files that plugins return from
  `extend_<component>_hookfiles` are loaded by path, whatever their name.
- **Routes.** Controllers extend the adapter's `AbstractController` or
  `AbstractApiController`. `preHandle()` is `final`: configure a route in
  `configureRoute()`, which runs before the login and capability checks.
  A `#[Route]` that declares no `methods`, and a route registered with
  `RouterInterface::register()` without `methods`, answers any method, as in
  Symfony. Declare the methods a route takes, and any other method gets `405`
  with `Allow`:
  `#[Route('/save', name: 'save', methods: ['POST'])]` or
  `$router->register('save', '/save', SaveController::class, 'save', methods: ['POST'])`.
- **Navigation.** The `navigation` shared prop is built by the
  `NavigationRegistryInterface` of `middag-io/ui` that the consumer binds in its
  container; no library ships an implementation. Without one, the prop is an
  empty tree.
- **Redirects.** Return the redirect answer of the library (`redirect()` or
  `redirectToRoute()` of the controller). Do not call the global `redirect()` of
  Moodle in a module: it ends the request before the library can send an Inertia
  visit to another site.
- **Refusals.** In a browser, a capability refusal shows Moodle's permission
  page and a missing login redirects to the Moodle login page; an Inertia visit
  that needs the login gets `409` with `X-Inertia-Location`; a logged-in caller
  who is refused gets `403`. JSON callers get JSON errors (401, 403).
- **Web service tokens.** The API accepts a token only on an entry point
  without Moodle cookies (one that defines `NO_MOODLE_COOKIES` as true before
  Moodle's setup, or a native route declared with `cookies: false`), and only
  for the external services listed in
  `AbstractApiController::acceptedTokenServices()`. The list is empty by
  default, so an API served to tokens overrides it with the shortnames from
  its `db/services.php`. Send the token in the `X-Middag-Token` header:
  `Authorization: Bearer` also works on the plugin's own endpoint, but Moodle
  5.3 takes it for its own API keys on `r.php`. A token in the address
  (`wstoken`) is refused with 401, and the answer names the header.
- **Queue and schedule.** A queued transport is declared in `MessengerOptions` with
  the DSN `moodle-adhoc://<name>` and the option `task`, a subclass of
  `AbstractMessengerAdhocTask` that returns the plugin's kernel class from
  `kernelClass()`. Cron runs one envelope per task through the framework's
  Worker, so Symfony's retry and failure listeners are the only retry logic.
  Failed messages go to a transport with the DSN `moodle-failed://default`,
  kept in a table the plugin declares in its own `db/install.xml` and passes to
  `MoodleBootstrap`; the container does not compile without it.
  `cli/failed_messages.php` calls `FailedMessagesCli::run()` to list, retry and
  remove them, `cli/run_recurring.php` calls `RecurringCommandCli::run()` to run
  a recurring command by hand, and `cli/debug_log.php` calls
  `DebugLogCli::run()` to turn on the detailed log of one part for up to 60
  minutes. A `#[RecurringCommand]` reaches Moodle's cron through a hand-written
  `db/tasks.php` that calls `ScheduledTaskProjection::row()` once per
  `AbstractRecurringCommandTask` subclass and boots nothing. Moodle's cron has
  five clock fields, one time zone and one schedule per task class, so `every:`,
  `timezone`, `jitter`, `transports`, a seconds field and macros such as
  `@daily` are refused when the container compiles and when the row is built.
- **Input time zone.** A date-time a person types without an offset
  (`2026-12-11T10:00`), and a calendar date, are read in the user's Moodle time
  zone: `$CFG->forcetimezone` first, then the user's own setting, then the
  site's. To read them in UTC, register it in the composition root:

  ```php
  $builder->register(
      \Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface::class,
      \Middag\Framework\Shared\Date\UtcInputTimeZoneProvider::class,
  );
  ```
  (MDL-028, item 47).
- **Mail of a test site.** The mail of a plugin goes to the real people in every
  site, a test one included. To protect them, set `$CFG->divertallemailsto` (and
  `$CFG->divertallemailsexcept` for who may receive their own), or
  `$CFG->noemailever` to send nothing. They hold in a page and in the queue.
- **Event bridge.** `MoodleHostEventBridge` lives in memory inside one process and
  does not reach Moodle's Hooks API or Events API. Native Moodle code uses those
  directly.

The `@api` surface and its rules are in [`API-STABILITY.md`](API-STABILITY.md).

## Documentation

The architecture and reference of this adapter live on
[docs.middag.dev](https://docs.middag.dev/framework/reference/adapters/moodle/).
This repository keeps the README, [`API-STABILITY.md`](API-STABILITY.md), the
[`CHANGELOG.md`](CHANGELOG.md) and the decision records in
[`docs/decisions/`](docs/decisions/).

## Development

```bash
git clone https://github.com/middag-io/middag-php-moodle
cd middag-php-moodle
composer install
```

Run the quality gates and the test suite:

```bash
composer check   # PHP-CS-Fixer (dry-run) + Rector (dry-run) + PHPStan
composer test    # PHPUnit (includes the isolation and loadability guard tests)
```

Git hooks are configured automatically via `post-install-cmd`. The `commit-msg`
hook enforces [Conventional Commits](https://www.conventionalcommits.org/).

### Working against a sibling framework checkout

This package declares **no** `repositories` entries: `middag-io/framework` (and
every other dependency) resolves from the default Composer registry. To edit
the framework and the adapter side by side, declare the path repository in the
**consuming (root) project's** `composer.json` — Composer only reads the root
package's `repositories`; entries inside a dependency would be ignored anyway:

```json
{
    "repositories": [
        {"type": "path", "url": "../middag-php-framework", "options": {"symlink": true}}
    ]
}
```

This is a **development-only** convenience in the consumer. Published releases
of this package always resolve through the normal Composer registry.

### `composer.lock` is gitignored

Like a typical library, this repo does not commit `composer.lock`; consumers pin
versions in their own application. Because local development may resolve the
framework through a consumer-declared path repository, a **local**
`composer.lock` can show path or dev references. That is expected local
development state and **not** a defect in the released package.

The platform is pinned to PHP 8.3 (`config.platform.php` `8.3.0`), so a local
install resolves the Symfony 7.4 line whatever PHP runs Composer. CI runs the
checks and the tests on PHP 8.3, 8.4, 8.5 and 8.6 with the pin, a `highest`
job on 8.4, 8.5 and 8.6 without it that asserts the Symfony components resolve
to 8.x, a PHPStan ceiling pass at PHP 8.6 (`composer check:stan:ceiling`), and
PHPStan against the Moodle stubs of 4.5, 5.0 (transition only), 5.1, 5.2 and 5.3
([Platform](https://docs.middag.dev/libraries/reference/platform)).

See [`CONTRIBUTING.md`](CONTRIBUTING.md) for the full contributor setup,
including the dependency-resolution notes.

### Commit format

```
type(scope): description

Types: feat, fix, chore, docs, style, refactor, perf, test, build, ci, revert
```

### Releases

Releases are managed by [release-please](https://github.com/googleapis/release-please).
Conventional commits merged to `main` open a Release PR automatically.

This library is part of the open-source `middag-php-*` version family
(currently `2.0.0` release candidates). Only the MAJOR is shared across the
family; the MINOR is per library, and the maintainers open and close each
repository's `2.N` release window. A `feat:` commit needs that window open (or a
MAJOR window); a minor does not break, apart from one
[rare exception](API-STABILITY.md#extending). A consumer requires each package it imports
with `^2.0`, or with the MINOR whose features it uses.
See [API-STABILITY.md](API-STABILITY.md#versioning) and
[Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).

## Help and status

- **Status:** support starts at `2.0.0`. See
  [Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).
- **Documentation:** [Reference — Moodle Adapter](https://docs.middag.dev/framework/reference/adapters/moodle/)
  on docs.middag.dev.
- **Questions and bugs:** [GitHub issues](https://github.com/middag-io/middag-php-moodle/issues).
- **Security reports:** see [`SECURITY.md`](SECURITY.md) (security@middag.io).
  Do not open a public issue.
- **Contact:** opensource@middag.io for open-source questions and
  contributions; services@middag.io for services around these libraries.
- **Changes:** [`CHANGELOG.md`](CHANGELOG.md).

## License

Licensed under the [Apache License 2.0](LICENSE). See [`NOTICE`](NOTICE) for
attribution.
