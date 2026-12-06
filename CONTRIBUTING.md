# Contributing

Thanks for your interest in contributing to `middag-io/moodle`, the Moodle host
adapter for the [MIDDAG framework](https://github.com/middag-io/middag-php-framework).

## Getting started

Requirements: PHP 8.3+ and Composer 2.

```bash
git clone https://github.com/middag-io/middag-php-moodle
cd middag-php-moodle
composer install
```

`composer install` registers the Git hooks (`core.hooksPath .githooks`); the
`commit-msg` hook enforces Conventional Commits.

## Dependency resolution

This adapter builds on the OSS `middag-io/*` packages (`framework`, `ui`) and on
`michaelmeneses/moodle-stubs` for static analysis. All dependencies are OSS or
host-provided; no private infrastructure is required.

- **Local development** against a sibling framework checkout is wired in the
  consuming project, not here: this package declares no `repositories` entries.
  To edit the framework and the adapter together, clone `middag-php-framework`
  next to this repo and declare a path repository
  (`{"type": "path", "url": "../middag-php-framework", "options": {"symlink": true}}`)
  in the **consumer/root** `composer.json`. Composer only reads the root
  package's `repositories` — entries inside a dependency are ignored — so this
  is a development-only convenience with no effect on published releases.
- `composer.lock` is **gitignored**. A local lock that references path or dev
  versions of the framework is expected development state — **not** a defect in
  the released package.
- **The platform is pinned to PHP 8.3** (`config.platform.php` `8.3.0`): a
  local install resolves the Symfony 7.4 line whatever PHP runs Composer. CI
  removes the pin in its `highest` job to prove Symfony 8.x on PHP 8.4, 8.5
  and 8.6
  ([Platform](https://docs.middag.dev/libraries/reference/platform)).
- CI and external consumers resolve the `middag-io/*` packages from
  [Packagist](https://packagist.org/packages/middag-io/) — no private mirror and
  no credentials. They install with `composer require` from the default Composer
  registry; no manual `repositories` entry is required.

## Quality gates

Every change must pass:

```bash
composer check   # import boundaries + PHPStan + PHP-CS-Fixer (dry-run) + Rector (dry-run)
composer test    # PHPUnit
```

Auto-fix style and Rector findings with:

```bash
composer fix
```

The adapter isolation guard test (`tests/AdapterPluginIsolationTest.php`, run as
part of `composer test`) enforces that the adapter never imports any non-OSS
MIDDAG namespace or package. Keep `src/` free of those imports — the adapter
must remain consumable on its own.

### Integration suite (real Moodle)

`composer test` never needs Moodle. The integration suite does: it runs in
the "Integration" jobs of [`ci.yml`](.github/workflows/ci.yml), which are part
of the required "CI required" check. To run it locally:

1. Install a Moodle site (4.5 to 5.3) with the two fixture plugins copied in:
   `tests/Integration/fixtures/local_fixtureone` to `local/fixtureone` and
   `tests/Integration/fixtures/local_fixturetwo` to `local/fixturetwo` (under
   `public/` on Moodle 5.1+), then finish the install or upgrade.
2. From this checkout, after `composer install`:

```bash
MIDDAG_MOODLE_ROOT=/path/to/moodle composer test:integration
```

`MIDDAG_MOODLE_ROOT` is the Moodle dirroot that holds `config.php`. The
bootstrap fails, never skips, when the site or a fixture plugin is missing.
The tests work on the site itself and remove the users, roles and cache
items they write; use a throwaway site. On PHP 8.4, run with
`-d opcache.jit=disable`, as CI does.

### PHPStan baseline (accepted debt)

`phpstan-baseline.neon` holds 89 entries. They are accepted debt: the number
may only go down, and new code adds no entry. Most come from analysing one
code base against the stubs of every supported Moodle version:

- `core\message\message` exposes its fields through magic accessors over
  private properties (`property.private`, `assign.propertyType`).
- The stubs type contexts as `context` while the code passes the
  `core\context\*` classes that alias it (`argument.type`).
- Guards that keep the code safe on older Moodle versions read as always true
  or always false on the newest stubs (`*.alwaysTrue`, `*.alwaysFalse`,
  `nullCoalesce.property`, `isset.property`).
- `@api` traits that the library ships for hosts but does not use itself
  (`trait.unused`).

When a change touches a file with baseline entries, fix the entries it makes
easy to fix and regenerate the baseline with
`vendor/bin/phpstan analyse --configuration=.phpstan.neon --generate-baseline phpstan-baseline.neon`,
then update the number above.

## Commit and PR conventions

- [Conventional Commits](https://www.conventionalcommits.org/): `type(scope): description`.
  Types: `feat`, `fix`, `chore`, `docs`, `style`, `refactor`, `perf`, `test`,
  `build`, `ci`, `revert`.
- Keep pull requests focused. Update tests and docs alongside code.
- Releases are cut **exclusively** by
  [release-please](https://github.com/googleapis/release-please) from commits
  merged to `main`, never by a manual tag. Every PR runs the version-family
  check `php-version-family-check / check`.
- Only the MAJOR version is shared across the `middag-php-*` libraries; the
  MINOR is per library, and the maintainers open and close each repository's
  `2.N` release window. A `feat:` commit needs that window open (or a MAJOR
  window). The rules are in
  [`API-STABILITY.md`](API-STABILITY.md#versioning) and on
  [Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).

## Code of conduct

This project has a [Code of Conduct](CODE_OF_CONDUCT.md). By participating you
agree to uphold it; the reporting contact is listed there.
