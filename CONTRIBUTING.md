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
of the required "ci-gate" check. To run it locally:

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
items they write; use a throwaway site. `MIDDAG_REDIS` (`host:port`)
names a Redis server of the tests only, for the cache in the Redis store of
Moodle. Run the suite as a user other than root, which no permission stops. On PHP 8.4, run with
`-d opcache.jit=disable`, as CI does.

### The public cases (real Moodle)

[`tests/Cases`](tests/Cases/README.md) runs the cases of
[`middag-io/test-cases`](https://github.com/middag-io/tests-middag-cases) inside
a Moodle that Docker starts. They are the "Cases" jobs of
[`ci.yml`](.github/workflows/ci.yml), part of the required "ci-gate" check. A
change that makes a known case pass, or another one fail, corrects the list of
its set in the same pull request.

### PHPStan level and baseline (accepted debt)

PHPStan analyses `src/` at **level 8** (`.phpstan.neon`), and the ceiling pass
(`composer check:stan:ceiling`) repeats it at `phpVersion` 8.6.

`phpstan-baseline.neon` holds 185 entries, grouped in four sections, each
headed by the reason the group exists. The entries are the **union of the five
`moodle-stubs` series** the `stan-matrix` job analyses (~4.5.0 to ~5.3.0),
with the highest `count` each series reports; a baseline generated against one
series leaves the other four jobs red, because each series writes the same
host signature a little differently. The file's header carries the loop that
regenerates it. They are accepted debt: the number may
only go down, and new code adds no entry. Nearly all of them come from
analysing one code base against the stubs of every supported Moodle version:

1. Moodle globals and host values that carry no static type (`$DB`, `$PAGE`,
   `$USER`, and whatever `get_record()` answers), so a call or a property read
   on one is reported although the runtime object has the member.
2. Properties of host classes the stubs declare private or type differently
   from what the host accepts, `core\message\message` above all, whose fields
   are written through magic accessors.
3. Host signatures the stubs type more loosely or more strictly than the
   runtime: a legacy global alias (`context`, `moodle_url`, `admin_setting*`)
   against the canonical `core\*` type, `lang_string|string`, and constants
   the stubs define as null placeholders (`SITEID`, `PARAM_*`).
4. Version branches that the stubs of one Moodle line fold to a constant: the
   library supports 4.5 to 5.3 from one tree and asks before calling an API
   that moved.

When a change touches a file with baseline entries, fix the entries it makes
easy to fix and regenerate the baseline with
`vendor/bin/phpstan analyse --configuration=.phpstan.neon --generate-baseline phpstan-baseline.neon`,
for each of the five series, merge them keeping the highest `count`, then put
the groups and their comments back, restore the `composer.json` constraint and
update the number above. The header of `phpstan-baseline.neon` has the loop.

### Coverage floor

The CI measures line coverage once, with PCOV, on the static-checks PHP
version, and fails below the floor declared in
[`ci.yml`](.github/workflows/ci.yml) (`coverage-floor`). The floor is the
measured value rounded down: it exists to catch a drop, not to set a target.

The floor is **aggregate line coverage**: `covers` markers are not used to
narrow what counts. A test class carries a covers marker only when someone
writes it by hand, with the reason; `php_unit_test_class_requires_covers` is
off in [`.php-cs-fixer.dist.php`](.php-cs-fixer.dist.php) so that the
formatter never injects `#[CoversNothing]` into a class that has none, which
would drop that test's coverage and lower the floor without anyone deciding
it. Whether a test proves a behaviour, rather than merely running it, is the
job of the mutation check, not of line coverage.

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
