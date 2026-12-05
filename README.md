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

### One host plugin per site

One host plugin per site; other plugins contribute through the host's
`extend_<component>_hookfiles` callback. The host plugin's component lives in
one process-wide slot
(`Middag\Moodle\Config\ComponentContext`), a single-host model like the
framework's `Middag\Framework\Kernel\HostContext`, except that here the first
write wins and a different one throws. Moodle includes the `lib.php`
of every plugin with a callback in use, and cron runs every plugin's tasks in
one process, so two host plugins on one site would share this slot.

- The first `ComponentContext::configure()` of the process stays. The same
  component and autoload function again is a no-op.
- Another component, or the same component with another autoload function,
  throws `MoodleConfigurationException` instead of silently scoping capability
  checks, base URLs and config, cache and string access to the other plugin.
- Call `configure()` first in every entry point (page, task, CLI script,
  upgrade step, web service function, event observer) and let the exception
  surface there. Code that skips it runs with whatever component the process
  already holds.
- Code Moodle runs on every request is different: a fatal there breaks the
  whole site. If `lib.php` or a site-wide hook callback such as `after_config`
  configures the adapter, catch the exception, set a local flag, log one
  warning, and make that code skip the adapter while the flag is set.
  `isConfigured()` is true there: the slot belongs to the other plugin.
- In cron, the first plugin whose task runs holds the slot. The other plugin's
  tasks then fail on every run and show the exception in the task logs.
- `reset()` is for test isolation only; production code never calls it.

### What it does not include

- No product features, business rules, or governed domain capabilities.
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
| Sibling libraries | `middag-io/framework` `>=2.0.0-rc.6 <2.0.0-rc.10` and `middag-io/ui` `^2.0.0-rc.7` during the release candidates; `^2.0` from `2.0.0` |
| Moodle | 4.5, 5.1, 5.2 and 5.3, on the PHP versions of the table below |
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

The Moodle range follows upstream support and belongs to this adapter: adding a
Moodle version is a minor, and dropping one at the end of Moodle security
support is not a breaking change. Moodle 5.0 is outside the range; its stubs stay in the
PHPStan matrix while 4.5 is in range, with no support promise. Support starts at `2.0.0` (see [Versioning and
compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility)).

## Installation

```bash
composer require middag-io/moodle
```

This pulls `middag-io/framework` and `middag-io/ui` automatically.

> The `middag-io/*` packages are published on [Packagist](https://packagist.org/packages/middag-io/),
> so they resolve from the default Composer registry with no extra
> configuration. No manual `repositories` entry is required.

Moodle 4.5 runs up to PHP 8.3: resolve the `vendor/` you ship to it on PHP 8.3
([Moodle adapter reference](https://docs.middag.dev/framework/reference/adapters/moodle/)).

## Wiring it into a host plugin

- **Hookfile name.** `MoodleHookfileLoader` looks for `middaglib_hooks.php` in
  the dataroot, in `local/` and in the active theme. A host that uses another
  name for these site-level files passes it to the loader; a file under any
  other name is skipped without a report. Files that plugins return from
  `extend_<component>_hookfiles` are loaded by path, whatever their name.
- **Routes.** Controllers extend the adapter's `AbstractController` or
  `AbstractApiController`; the kernel refuses `#[Auth]` on any other
  controller. `preHandle()` is `final`: configure a route in
  `configureRoute()`, which runs before the login and capability checks.
  A `#[Route]` that declares no `methods`, and a route registered with
  `RouterInterface::register()` without `methods`, answers `GET` only (and
  `HEAD`); any other method gets `405`. A route that takes a form or JSON
  `POST`, or another method, declares it:
  `#[Route('/save', name: 'save', methods: ['POST'])]` or
  `$router->register('save', '/save', SaveController::class, 'save', methods: ['POST'])`.
- **Navigation.** The `navigation` shared prop is built by the
  `NavigationRegistryInterface` of `middag-io/ui` that the consumer binds in its
  container; no library ships an implementation. Without one, the prop is an
  empty tree.
- **Refusals.** In a browser, a capability refusal shows Moodle's permission
  page and a missing login redirects to the Moodle login page; an Inertia visit
  that needs the login gets `409` with `X-Inertia-Location`; a logged-in caller
  who is refused gets `403`. JSON callers get JSON errors (401, 403).
- **Web service tokens.** The API accepts a token only on an entry point that
  defines `NO_MOODLE_COOKIES` as true before Moodle's setup, and only for the
  external services listed in `AbstractApiController::acceptedTokenServices()`.
  The list is empty by default, so an API served to tokens overrides it with
  the shortnames from its `db/services.php`.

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
MAJOR window); a minor never breaks. A consumer requires each package it imports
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
