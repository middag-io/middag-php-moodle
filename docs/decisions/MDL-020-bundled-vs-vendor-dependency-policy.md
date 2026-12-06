---
title: 'Normal Composer dependencies, without namespace scoping'
status: accepted
date: 2026-07-27
last-updated: 2026-11-13
lang: en
domains: [dependencies]
deciders: [leadership]
decision: 'Normal namespaces, no scoping; overlap with Moodle-bundled libraries is managed by major checks and a small footprint.'
related: [MDL-001, MDL-005]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-020: Normal Composer dependencies, without namespace scoping

## Context

Moodle core bundles some third-party libraries and registers their namespaces globally on every request, outside Composer. When this adapter requires a package in one of those namespaces, PHP loads whichever copy its autoloaders reach first, and that order depends on how the consumer bootstraps. A major-version gap between the two copies can break at runtime. The question is how the adapter declares such dependencies.

## Considered Options

1. Rewrite the namespaces of shared dependencies at build time (scoping).
2. Declare nothing that Moodle bundles and rely on Moodle's copy.
3. Leave the overlap undocumented, as a generic Moodle plugin problem.
4. Declare dependencies normally, check each overlapping package's major version against the copy Moodle bundles before a bump or a raise of the supported Moodle range, keep the dependency footprint small and remove overlapping packages that are not used. ← chosen

## Decision

The adapter declares its Composer dependencies with their normal namespaces, with no build-time scoping and no reliance on Moodle's bundled copies. Packages whose namespaces Moodle also registers are a known risk, managed by process: before such a package's major version is bumped, or the supported Moodle range is raised, its major is checked against what those Moodle versions bundle. The footprint stays small, with a contracts package wherever interfaces are enough, and an overlapping package the adapter does not use is removed rather than kept. Which copy wins at runtime is a property of the consumer's bootstrap order, which this package cannot fix.

The OSS purity check of the CI allows only the runtime closure of `composer.json` and the Moodle host API. Two host namespaces that are not `core` or `core_*` are allowed there as a deliberate exception: `tool_mfa`, the core MFA admin tool that Moodle ships in every supported version and whose second-factor state `MoodleAuthenticator` reads (MDL-024), and `Slim`, the router Moodle bundles for its own routes and that the native router bridge reaches through `core\router` (MDL-001). Both are part of Moodle, not Composer packages of this adapter, so they are neither declared nor bundled. The closure itself includes the packages that `middag-io/framework` and `symfony/mailer` require (`doctrine/*`, `dragonmantank/cron-expression`, `egulias/email-validator`, `phpdocumentor/*`, `phpstan/phpdoc-parser`, `webmozart/assert`).

## Consequences

- (+) `composer.json` states what the adapter really runs against, and its versions move independently of Moodle's.
- (+) No build step is added to an OSS library.
- (−) The winning copy depends on the consumer's bootstrap order, so a major gap can still surface in one hosting layout and not another.
- (−) The checks are manual.
- (+) The one package that did sit in `require` without a call site, `firebase/php-jwt`, is gone (middag-io/middag-php-framework#110): it was the clearest case of the clause above, since Moodle bundles a 6.x copy under the same namespace. The downstream proprietary packages that do use it require `^7.0` themselves, so nothing in the family resolved it through this adapter.

## Enforcement

| Decision clause | Verification | State |
|---|---|---|
| Overlapping namespaces and the known version gaps | doc `docs-middag-dev:docs/framework/reference/adapters/moodle/shared-namespace-dependencies.md` | coded |
| Major check of overlapping packages before a bump | test `tests/Integration/BundledNamespaceOverlapTest.php` (`everyMajorGapWithMoodleIsListed`, accepted gaps in `tests/Integration/bundled-major-gaps.json`) on Moodle 4.5 and 5.3 | coded |
| No unused overlapping dependency | test `tests/Integration/BundledNamespaceOverlapTest.php` (`noOverlappingRequirementIsUnused`) | coded |
| Only the runtime closure and the Moodle host API (with the `tool_mfa` and `Slim` exception) are referenced from `src/` | CI OSS purity job of the shared `php-library-ci` workflow (`allowed-packages`, `allowed-namespaces` of the `ci` job in `.github/workflows/ci.yml`) | coded |
