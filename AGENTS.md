# AGENTS.md — middag-io/moodle

Claude Code and Codex read this file; there is no `CLAUDE.md` in this repository.

Agent guide: conventions and gotchas for working on this repo. Contributor
setup lives in `README.md` / `CONTRIBUTING.md`. The supported surface and its
rules live in [`API-STABILITY.md`](API-STABILITY.md); architecture and
reference live on [docs.middag.dev](https://docs.middag.dev/framework/reference/adapters/moodle/).

## What this package is

OSS (Apache-2.0) Moodle host adapter for the MIDDAG framework. It implements
the framework's ports on top of Moodle's runtime APIs (kernel and bootstrap,
config, database, logging, mail, cache, filesystem, translation, session,
access, HTTP and Inertia, Messenger transports) plus stateless Moodle API
wrappers (`Support/`), the typed host domain (`Domain/`), declarative plugin
definitions (`Definition/`) and admin settings types (`Settings/`).

- **Depends on** `middag-io/framework` `^2.0` and `middag-io/ui` `^2.0`; while
  `2.0` is a release candidate, `composer.json` requires the lowest candidate of
  each that this release needs (`Form/` implements the ui form contracts), on
  PHP 8.3 to 8.6.
  `composer.json` is the source of truth for every constraint.
- **Consumed by** a Moodle plugin (any `local_*`/`mod_*`) that declares its own
  `final class Kernel extends \Middag\Moodle\Runtime\Kernel` and its own
  composition root. No plugin is bundled here.
- **Never imports non-OSS MIDDAG namespaces or plugin code**, enforced by
  `tests/AdapterPluginIsolationTest.php` (part of `composer test`).

## Structure (`src/`)

| Directory | Contents |
|-----------|----------|
| `Bus/` | `MoodleAdhocTransport` (Symfony `TransportInterface` over adhoc tasks), `AbstractMessengerAdhocTask` (one envelope per task), `MoodleFailureTransport` and `FailedMessagesCli`, `ScheduledTaskProjection` and `AbstractRecurringCommandTask` (`#[RecurringCommand]` to `db/tasks.php`), `MoodleHostEventBridge` (in memory only), `MoodleUserContext` |
| `Cache/` | `MoodleMucAdapter` (Symfony cache adapter over a MUC area the plugin declares) |
| `Config/` | `MoodleConfigResolver` (framework `ConfigResolverInterface`) |
| `Database/` | `MoodleConnectionAdapter`, `MoodleSqlDialect`, `TransactionManager`, `Schema/XmldbSchemaAdapter` |
| `Definition/` | Declarative plugin definitions, all suffixed `*Definition`, plus `Contract/DefinitionInterface` |
| `Domain/` | 16 host capability areas (Backup, Calendar, Completion, Context, Course, CustomField, Enrolment, Event, File, Grade, Group, Message, Platform, Role, Task, User): entities, DTOs, enums, services. Services implement local `*/Contract/` interfaces (host domain, not framework ports) |
| `Exception/` | Adapter exceptions; each extends the framework's `MiddagInfrastructureException` |
| `Filesystem/` | `MoodledataFilesystem` (framework `FilesystemInterface` over the dataroot) |
| `Form/` | `MformRenderer`, `MformFieldMapper`, `MformElementSpec`, `DraftFileValueMapper` |
| `Http/` | `MoodleResponseEmitter` (host emitter), `MoodleExceptionRenderer`, `Controller/{AbstractController,AbstractApiController}`, `Contract/{MoodleControllerInterface,RouterInterface}`, `Routing/` (router, loader, URL generator), `Security/` (authenticator, sesskey verifier, login policy, `XSRF-TOKEN` cookie), `Session/` (host session storage and flash), `Inertia/`, `Client/MoodleDestinationGuard` |
| `Logging/` | `MoodleLogger` (PSR-3), `ErrorLogLogger`, `MoodleActorResolver`, `MoodleOriginResolver` |
| `Mail/` | `MoodleMailTransport` (`@internal`, Symfony mailer transport over `email_to_user()`) |
| `Output/` | `MoodleView` (`@internal`), `MoodleRenderer`, `AbstractBlock`, `NavbarService`, `Widget`, `Table/` |
| `Persistence/` | `UpgradeHelper`, `VersionTracker`, `Query/SqlGenerator` |
| `Privacy/` | `PrivacyProvider` (stateless delegate) and `Contract/` |
| `Runtime/` | `Kernel` (abstract, one instance per plugin class), `MoodleBootstrap`, `MoodleContainerCache`, `ContainerFactory`, `HostCallback`, `MoodleHostContext`, `MoodleComponentNameResolver`, `MoodleMaintenanceGate`, `MoodleLibraryVersionCheck`, `Container/` (compiler passes), `Loader/{FacadeLoader,MoodleHookfileLoader}` |
| `Security/` | `MoodleCapabilityChecker`, `MoodleCapabilityMap`, `Enum/`, `ValueObject/` |
| `Settings/` | Settings as code: `AbstractSetting`, `Page`, `SettingsNamingPolicy`, `SettingsResolver`, `Enum/`, and `Type/` with the DSL classes that mirror Moodle's `admin_setting_*` types |
| `Shared/` | Closed vocabulary: `Enum/`, `Util/` only |
| `Support/` | Stateless Moodle API wrappers named `*Support`, the `Moodle` static aggregator and `CrudConventionResolver` |
| `Translation/` | `MoodleTranslator` (Symfony `TranslatorInterface` and the framework's `TranslationProbeInterface` over Moodle strings) |
| `WebService/` | `AbstractExternal` (Moodle external API base) |

Which framework port each class implements, and the class and promise of each
port, is the [Ports](API-STABILITY.md#ports) table of `API-STABILITY.md`. Keep
it current when a class starts or stops implementing a port.

## Stability tags

- Every type in `src/` carries exactly one of `@api` or `@internal`
  (`tests/Tooling/ApiStabilityTagTest.php`). A type with no tag
  would be `@internal`, but the test refuses it.
- `@api` types are listed in "The public surface" of `API-STABILITY.md`
  (`tests/Tooling/ApiStabilityListTest.php`). There is no `@experimental`
  tier: `tests/Architecture/NoExperimentalTagTest.php` refuses the tag in `src/`.
- A security guarantee names its test in "Security guarantees"
  (`tests/Tooling/SecurityGuaranteeIndexTest.php`). Renaming such a test means
  updating the table in the same change.

## Naming rules

- **Host prefix `Moodle*`** when the basename would otherwise be generic or
  collide across libs: `MoodleTranslator`, `MoodleLogger`, `MoodleRouter`,
  `MoodleView`, `MoodleRenderer`, `MoodleMailTransport`,
  `MoodleConnectionAdapter`, …
- **No prefix** for names faithful to a Moodle API surface (`Mform*`,
  `Xmldb*`, `UsersTable`) and for low-ambiguity adapters (`RouteLoader`,
  `TransactionManager`, `VersionTracker`, `PrivacyProvider`).
- `Definition/` classes are suffixed `*Definition`; `Support/` wrappers are
  suffixed `*Support`; local interfaces live in `Contract/` subdirectories.

## Guard tests (run under `composer test`)

- `tests/ClassLoadabilityTest.php`: every PSR-4 symbol under `src/` must
  autoload **without a Moodle runtime**, except the documented host-only
  exclusions (classes requiring Moodle files at file scope or extending core
  classes). A class that cannot load standalone goes on the exclusion list
  with the reason, or the test fails.
- `tests/AdapterPluginIsolationTest.php`: scans `src/` for non-OSS MIDDAG
  namespaces and plugin table literals; the adapter never references either.
- `tests/Architecture/`: static rules of the decision records (no composition
  root in the library, no facade base, no session lifecycle calls, the
  `Support/` state list, domain contracts that are not framework ports, …).
- `tests/Tooling/`: the stability tags, the public surface list, the security
  guarantee index and the README constraints.

Tests run without Moodle: `tests/bootstrap.php` provides minimal Moodle
function stubs whose return values are driven via `$GLOBALS`
(for example `$GLOBALS['__middag_test_component_dir']` for the component
registry). PHPStan resolves Moodle symbols through `michaelmeneses/moodle-stubs`.
The integration suite (`phpunit.integration.xml`) needs a real Moodle site.

## Gotchas

1. **One kernel per plugin.** Every public method of `Runtime\Kernel` is
   static and reaches the instance of `static::class`; a static call on the base
   class throws. Two plugins on one site hold two kernels, two containers and
   two facade slots. Never add process-wide state outside the kernel instance.
2. **Host paths:** resolve the plugin's directory through Moodle's
   component registry (`core_component::get_component_directory()`), as
   `MoodleHostContext` does. As a Composer dependency this package lives inside `vendor/`,
   never inside the plugin.
3. **Services are private.** Code outside the container reads only the ids
   tagged `middag.host_entry` and the facade accessors, which the framework's
   `HostVisibilityPass` makes public. Do not mark a service public to reach it
   from a host file.
4. **Facades belong to plugins.** This package ships no facade base and no
   facade (`tests/Architecture/NoFacadeBaseInTheLibraryTest.php`). A plugin
   writes its facade base over the framework's `AbstractFacade`, with its own
   slot from `facadeSlot()`. `Support\Moodle` is a static aggregator that
   returns fresh `*Support` instances, not a facade.
5. **`SettingsSupport` derives the config slug from a `{slug}_config` enum's
   short name.** Keys use the library's neutral default policy (MDL-021); a
   plugin injects its own prefix explicitly. PascalCase is normalised to
   snake_case first, and an enum whose name cannot be mapped onto
   `{slug}_config` is rejected with `InvalidArgumentException`, never resolved
   to a dead key. The adapter ships no config enum of its own.
6. **`Settings/Type/Storedfile` and `Domain/File/StoredFile`** differ only by
   case, on purpose: `Settings/Type/` mirrors Moodle's `admin_setting_*`
   naming, `Domain/` is the entity. Case-sensitive Linux CI guards collisions.
7. **No PDF surface.** Do not add PDF tooling here.
8. **Translation:** `MoodleTranslator` is Symfony's `TranslatorInterface`
   (`trans()`) plus the framework's `TranslationProbeInterface` (`has()`).
   The domain is the Moodle component (`messages`, `validators` and a null
   domain mean the plugin's own); parameters become properties of `$a` with
   the delimiters removed. Host errors propagate.
9. **`Form/MformRenderer` is the only form file allowed to reference
   `moodleform`** (it `require_once`s formslib at file scope, hence a
   documented loadability exclusion).
10. **Domain services implement local `Domain/*/Contract/` interfaces**: host
    domain surface, never framework ports
    (`tests/Architecture/DomainContractsAreNotFrameworkPortsTest.php`).
11. **`Support/` holds no state** outside the closed list of
    `tests/Architecture/SupportHoldsNoStateTest.php` (a registration seam the
    composition root writes, a cache of immutable host data, or a per-instance
    handle or memo of immutable host data, such as the plugin manager or the
    event list). A new piece of
    state is listed there with its category, or the test fails.

## Decision records

Architecture decisions live in [`docs/decisions/`](docs/decisions/) as `MDL-NNN` records in the
MIDDAG-MADR compact format: frontmatter, then Context → Considered Options
→ Decision → Consequences → Enforcement. A record states **why** (the choice, the alternatives, the
consequences); specification (class lists, inventories, flows, naming tables) lives in the reference
docs its Enforcement table points to, at docs.middag.dev. Ids are never reused; a record merged into another
stays as a `withdrawn` pointer. OSS records never cite proprietary record ids. `deciders` is a role id
(`leadership`), never a person. Every Enforcement row is `coded`: a clause that
no test or document can verify is stated in Consequences instead.

**`domains` vocabulary** (a record uses only these): `adapters`, `boundary`, `runtime`, `api`,
`versioning`, `di`, `settings`, `codegen`, `files`, `routing`, `dependencies`, `persistence`.

## Composer scripts

- `composer check`: `check:style`, then `check:rector`, then `check:stan`
- `composer check:stan:ceiling`: PHPStan at `phpVersion: 80600` (PHP 8.6)
  over the floor config (`.phpstan-ceiling.neon`); CI runs it on the 8.6 job
- `composer fix` / `composer fix:all`: auto-fix style and rector (`fix:all`
  re-runs style after rector)
- `composer test` / `composer test:cov`: PHPUnit (coverage via
  `XDEBUG_MODE=coverage`, text report)
- `composer lint:php83`: PHP 8.3 parse-level lint (`bin/lint-php83.sh`)
- Git hooks are registered by `post-install-cmd`/`post-update-cmd`
  (`core.hooksPath .githooks`); `commit-msg` enforces Conventional Commits.

## Installation data and domains (MFM-154)

An example URL, e-mail address or institution name never comes from a real installation — not in code, not in a test, not in a fixture, not in a docblock or a comment. Use what RFC 2606 and RFC 6761 reserve: `lms.example.org`, `aluno@example.org`, any name under `.example`, `.test`, `.invalid` or `.localhost`, an IP address of RFC 5737 (`203.0.113.0/24`, `198.51.100.0/24`, `192.0.2.0/24`), and "example institution" for a name.

The gate is the `github-source-domain-check` composite action of the `actions` repository, called as a step of CI. It reads every text file of the tree — code, tests, fixtures, documentation and comments alike — takes the host of each URL and the domain of each e-mail address, and fails on anything `.domain-allowlist` does not hold. Each failure is an annotation with the file, the line and the column, and it carries the name to write instead; the job summary holds the same hits as a table. Three classes pass by themselves: the reserved namespaces, a host with no dot, and an IP literal no public host answers on.

There is also a `pre-commit` hook in `.githooks/`, which runs the same check over the staged files. **The hook is a convenience, CI is the authority**: the hook is skippable (`git commit --no-verify`), it exits in silence when the component is not on the machine, and it does not run for an edit made in the GitHub interface. What guarantees the rule is the CI step.

**A new domain costs one line.** Every dependency that brings a domain asks for an entry in `.domain-allowlist`, lower case, with the reason after a `#`. That is the running cost of a gate that works by allowlist, and it is deliberate: the alternative is to write down the list of what to keep out, and `actions` is public. What cannot be rewritten at all — a literal a digest is computed from, a value an outside source publishes — goes to `.domain-baseline.json` with its reason written; a baseline entry that no longer matches anything fails the gate, so the file can only shrink. **Customer data never goes to the baseline.**

### The three limits of the gate

These are not pending work: they are the decided reach. In these three cases the guarantee is human, not automatic.

1. **An institution or a person's name in prose.** Out of reach by decision, not by a technical limit: `'institution' => 'Universidade Federal de ...'` and `'contact_name' => 'Ana Silva'` are neither a URL nor an e-mail address and pass untouched. The rule above still holds for them.
2. **A customer name inside an allowed suffix.** `*.localhost` and `.test` are allowed, so `customer.moodle.localhost` or `customer.test` pass. Stopping them would need a list of forbidden names, and the component lives in a public repository where naming a customer is forbidden.
3. **A product identifier that carries a customer name.** The slug of a consumer plugin, its table prefix and the repositories named after it are not hosts and are never read. Out of reach and out of this task: changing them would rename a plugin, its tables and its repositories.

Also out of reach, because it is not the repository's own text: `vendor/`, `node_modules/`, build output and the lock file of a package manager.

Running the same gate locally:

```sh
git clone --depth 1 https://github.com/middag-io/actions /tmp/mdg-actions
python3 -I /tmp/mdg-actions/github-source-domain-check/scripts/check.py run \
  --path=. --allowlist-file=.domain-allowlist --format=plain
```

## Releases

Managed by release-please from Conventional Commits merged to `main` (pull
requests target `main`; there is no `develop` branch). **Never create git tags manually.** Versioning
follows the `middag-php-*` version family rules on
[Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility),
stated for this lib in [`API-STABILITY.md`](API-STABILITY.md#versioning).
Support starts at `2.0.0`.

- **Commits:** `fix:` cuts a patch. `feat:` needs this repository's `2.N`
  window open (or a MAJOR window); the MINOR itself is cut by a
  `Release-As: 2.N.0` commit
  ([Releases](https://docs.middag.dev/libraries/reference/versioning-and-compatibility#releases)).
  Never `!`, `BREAKING CHANGE:` or `Release-As:` outside an open window: the
  version check refuses them.
- **Versioning:** only the MAJOR version is shared across the `middag-php-*`
  libs; the MINOR is per library, and the maintainers open and close each
  repository's `2.N` window.
- **Window check:** the `pr-checks` job in `.github/workflows/pr-checks.yml`
  runs `php-version-family-check / check` on the PR title and every non-merge
  commit against the repository variable `PHP_LIBS_OPEN_RELEASE` (empty =
  closed, `2.N` = MINOR window of this library, `X.0` = MAJOR window), which the
  maintainers set per repository. A held PR stays open, kept current by merging
  `main` (never rebase/force-push).
- **Consumers** require each `middag-io/*` sibling with `^2.0`: the shared
  MAJOR is the only version constraint between the libs.
