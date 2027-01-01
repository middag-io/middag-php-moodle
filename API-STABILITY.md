# API Stability

This document defines what is public and supported in `middag-io/moodle`, and
how the public surface may evolve, so consumers — the Moodle plugins built on
top of the adapter, and any proprietary layer above it — can depend on it
without guessing.

`middag-io/moodle` is a **host adapter**: it implements the host-bridge
contracts defined by `middag-io/framework` (and consumes `middag-io/ui`) against
Moodle's native APIs (`$DB` / `moodle_database`, `get_string()`, the capability
and file subsystems, XMLDB, scheduled tasks, external services), so domain code
written against the framework contracts runs unchanged on Moodle. It is
Apache-2.0 OSS and imports no proprietary MIDDAG code — enforced by
`tests/AdapterPluginIsolationTest.php`, which fails the build if `src/` imports
any non-OSS MIDDAG namespace.

## Stability levels

Every type carries a class-level annotation that states its stability:

| Annotation | Meaning |
|---|---|
| `@api` | **Public, supported surface.** Consumer plugins may call, instantiate, type-hint and catch these, implement an `@api` interface, and extend the named extension points. Changes follow [Versioning](#versioning); [Extending](#extending) says what each use is promised. |
| `@internal` | **Implementation detail.** May change or be removed in any release, including patches. Do not depend on these from outside the package. |

A type with no annotation is `@internal`. Every type in `src/` carries exactly
one of the two tags: `tests/Tooling/ApiStabilityTagTest.php` fails on a type
with none or with both.

There is no `@experimental` tier. Framework 2.0.0-rc.14 promoted every port to
`@api` and retired its own experimental tier, so the four types that implemented
an experimental port (`Runtime\Kernel`, `Runtime\Loader\FacadeLoader`,
`Runtime\MoodleComponentNameResolver` and `Database\TransactionManager`) are
`@api` with the full promise. `tests/Architecture/NoExperimentalTagTest.php`
fails on an `@experimental` tag anywhere in `src/`.

The public surface is the set of `@api`-annotated types: the adapter's
consumer-facing API — the `Domain\*` entities, DTOs and enums (except `CourseDto`, `UserDto`,
`GradeDto` and `CustomFieldValueDto`, which nothing in the library returns yet); the domain
`Contract/` service interfaces; the `Settings\*` and `Definition\*` builders; the
`Security` value objects, plus `Security\Enum\CapabilityRisk` and `Security\Enum\CapabilityType`; the `Privacy` provider
contracts and `Privacy\PrivacyProvider`; `Output\MoodleRenderer`,
`Output\Contract\ViewAdapterInterface` and `Output\NavbarService`, which renders the
consumer's own user-navigation dropdown (the library ships no menu items; the
consumer also names the capability that shows it and any extra template data); `Http\Contract\MoodleControllerInterface`, the controller
bases `Http\Controller\AbstractController` and `Http\Controller\AbstractApiController`,
`Http\Session\MoodleSessionStorage`, `Http\MoodleResponseEmitter`, the host emitter that sends a response with Moodle's headers already queued; the Moodle access strategies `Http\Security\MoodleAuthenticator`,
`Security\MoodleCapabilityChecker` and `Security\MoodleCapabilityMap`; the `Support\Moodle`
façade and the public `Support\*` Moodle API wrappers; the adapter-specific
`Exception\*` types; the `Output\Table` helpers; the `Output\AbstractBlock`
extension base a plugin's UI blocks/widgets subclass; `Form\DraftFileValueMapper`,
which maps the `uploadToken` of a `middag-io/ui` `FileValue` to a Moodle draft
area and back (on save, the submitted list decides which files are kept, and a
cleared field leaves the stored files in place); and the `WebService\AbstractExternal` extension base a plugin's
external classes subclass.

**Composition-root concretes are public too.** This adapter deliberately ships
no composition root: each plugin declares its own `Kernel` over the base
`Runtime\Kernel` and its own root, which builds the container with
`Runtime\MoodleBootstrap` and loads or dumps it with `Runtime\MoodleContainerCache`.
A consumer therefore *has* to name the host-bridge concretes it registers or
instantiates at boot, so those are `@api` — `Runtime\MoodleBootstrap`, `Runtime\MoodleContainerCache`,
`Runtime\HostCallback`,
`Runtime\MoodleLibraryVersionCheck`, `Runtime\MoodleDatarootCodeCheck`, `Runtime\MoodleStartCheck`,
`Exception\KernelBootException`,
`Bus\MoodleUserContext`, `Bus\MoodleHostEventBridge`,
`Bus\AbstractMessengerAdhocTask`, `Bus\AbstractRecurringCommandTask`,
`Bus\ScheduledTaskProjection`, `Bus\MoodleFailureTransport`, `Bus\FailedMessagesCli`, `Bus\RecurringCommandCli`,
`Logging\MoodleLogger`, `Logging\DebugLogCli`,
the domain services (`Domain\User\UserService`, `Domain\Enrolment\EnrolmentService`,
`Domain\Message\MessageService`, `Domain\Group\GroupService`,
`Domain\File\FileService`, `Domain\Platform\PlatformService`,
`Domain\Task\AdhocService`, `Domain\Task\ScheduledService`),
`Logging\MoodleActorResolver`, `Logging\MoodleOriginResolver`,
`Translation\MoodleTranslator`,
`Database\Schema\XmldbSchemaAdapter`, `Persistence\VersionTracker`,
`Persistence\Query\SqlGenerator`, `Persistence\UpgradeHelper`,
`Runtime\MoodleHostContext`, `Runtime\Loader\MoodleHookfileLoader`,
`Bus\MoodleAdhocTransport`, `Filesystem\MoodledataFilesystem`,
`Shared\Enum\TextFormat`, `Shared\Util\Debug`,
`Settings\SettingsResolver`,
`Support\DiBridgeSupport` (the composition root lists the services it exports
to Moodle's DI container with `registerExport()`) and
`Http\Contract\RouterInterface`. Prefer the **framework** contract as the type in
your own code — the concrete is public because you must *name* it when wiring,
not because you should depend on its shape. (`SqlGenerator` is the exception that
proves the rule: nothing binds `ConditionCompilerInterface` on Moodle, so a
container autowires the concrete off the type-hint itself.) The base
`Runtime\Kernel`, `Runtime\Loader\FacadeLoader`,
`Runtime\MoodleComponentNameResolver` and `Database\TransactionManager` are
named at boot too, and are `@api`.

Registering this package's `src/` by scanning the directory is not supported:
register by name the services you use. Classes such as
`Http\Routing\PluginAwareUrlGenerator` and `Http\Routing\RouteLoader`, which the router builds itself, are
`@internal` and are not meant to be autowired.

What stays `@internal` is the wiring a consumer never names: the remaining
host-bridge concretes (`MoodleConnectionAdapter`, `MoodleSqlDialect`,
`MoodleConfigResolver`, `MoodleMaintenanceGate`), what `MoodleBootstrap` and the kernel
connect by themselves (`MoodleMailTransport`, `MoodleInputTimeZoneProvider`, `MoodleView`
and `MoodleEnvironmentHint`: ask for `MailerInterface`, `InputTimeZoneProviderInterface`,
`ViewAdapterInterface` and the framework's `Environment`), and the
internal HTTP / kernel / support plumbing — including `Http\Routing\MoodleRouter`,
which the kernel builds and hands out as `Http\Contract\RouterInterface`; depend
on the interface instead.

`Support\RouterBridgeSupport` is `@api`:
route proxy classes call it to forward Moodle's native router requests to the
kernel. Static `db/*.php` generation belongs to internal development tooling;
it is not runtime API of this adapter.

## Extending

- **Using never breaks in a MINOR.** Calling, instantiating, type-hinting and
  catching an `@api` type keep working across MINOR and PATCH releases. Every
  rule of this section has the same single exception, the rare one stated below.
- **Implementing and extending bind both sides.** For an `@api` interface, or
  an `@api` class that is open to extension, a new method or a new parameter on
  an overridable method (even an optional one) is a **MAJOR** change. A new
  optional parameter is a MINOR change only on a `final` class, its constructor
  included.
- **Extension points carry the full promise.** The classes open to extension
  are the abstract bases (the controller bases,
  `Domain\AbstractMoodleEntity`, `WebService\AbstractExternal` and the other
  `Abstract*` types, except `Settings\AbstractSetting`) and three host wrappers extended in production:
  `Support\SettingsSupport`, `Support\NotificationSupport` and
  `Support\ThemeSupport`. Their overridable signatures change only in a
  MAJOR. `Runtime\Kernel` is extended too, by each plugin's
  `final class Kernel`, and is `@api`: its overridable signatures change
  only in a MAJOR, as the other extension points'.
- **`Settings\AbstractSetting` is not an extension point in `2.0.0`.** It is
  public so that a signature can receive any setting. Its abstract method is
  `@internal`: use the classes of `Settings\Type`.
- **`Output\AbstractBlock`.** A subclass must implement `setTitle(): void`
  (assign `$this->title`) and `processContent(): array` (return the template
  data), may override the `TEMPLATE` constant and declare its own constructor,
  may read and write the protected `$title` and `$attributes` properties, and
  may read the protected `$content` property, which holds the memoized
  `processContent()` result: `getContent()` assigns it on its first call, so a
  value written to it before then is discarded. Attributes set with
  `setAttribute()` reach the widget data as an `attributes` key (formatted by
  `getAttributes()`) unless `processContent()` returned one.
  `getTitle()`, `getContent()`, `setAttribute()`, `render()` and the protected
  `getAttributes()` are `final`: the lazy title, the once-per-instance content
  memoization and the widget rendering pipeline belong to the base class.
- **The other host wrappers carry the full promise.** The remaining
  `Support\*` wrappers and the other classes that wrap a Moodle API are
  `final` and not for extension, as before, and their signatures follow the
  `@api` regime like any other: they change only in a MAJOR, with deprecation
  before removal ([Deprecation](#deprecation)). The adapter holds and the
  consumer absorbs: a consumer registers and calls them by name, and a MINOR
  of this adapter never takes that call away.
- **Moodle changed a wrapped API: addition in a MINOR, removal in the MAJOR.**
  When the host changes that API, a MINOR adds the new form and marks the old
  one `@deprecated`, naming the replacement; the old form stays until a MAJOR.
  The removal follows [Deprecation](#deprecation). While the old form can be
  kept, following the host is not a reason to change a published signature in a
  MINOR. A consumer migrates to the added API in a MINOR of its own.
- **One rare exception.** When the host itself breaks and there is no way to
  keep the old form, the break may ship outside a MAJOR. It is always announced
  in the official documentation, with what to change in the code.
- **Concrete classes are `final`.** Every concrete `@api` class that is not a
  named extension point is `final`, the entities that extend
  `Domain\AbstractMoodleEntity` included.
- **Compose, do not extend.** A consumer that needs its own client or service
  on top of a `final` concrete composes it. A plugin's HTTP client takes the
  container's `HttpClientInterface` as a constructor dependency and does not
  wrap or extend it.
- **Parameter names.** Parameter names of `@api` methods are part of the
  contract: callers may pass named arguments, so renaming a parameter is a
  breaking change. They are camelCase. Moodle ids keep Moodle's one-word
  spelling (`$userid`, `$courseid`, `$contextid`, `$cmid`) and are not renamed
  to camelCase. The one exception is a parameter that its docblock marks
  `@internal`, such as `$host` of `MoodleSessionStorage`: it is not promised.
  Before 2.0.0, the first parameter of `AbstractController::renderFromWidget()`
  was renamed from `$vueComponent` to `$widget`: a caller that passes it by
  name uses the new name.

## Static entry points

Domain code is never required to make a static call: a service takes its
dependencies through its constructor. The static entry points are a closed
list, because Moodle reaches a plugin through files and callbacks that receive
no container (`index.php`, `lib.php` callbacks, hook and event callbacks,
tasks, the privacy provider, `db/tasks.php`, CLI scripts):

- the plugin's `Kernel`, over `Runtime\Kernel`: its static methods are the
  host API, and each reaches only the instance of the class it is called on;
- the plugin's facade base and its facades, over the framework's
  `AbstractFacade`, each plugin with its own slot (see
  [Facade slot](#behaviour));
- `Support\Moodle`, the static aggregator of the Moodle API wrappers, and the
  static methods of the `Support\*` wrappers ([MDL-003](docs/decisions/MDL-003-support-layer-pattern.md));
- the helpers a host file calls before or without a kernel:
  `Bus\ScheduledTaskProjection::row()` (from `db/tasks.php`),
  `Bus\FailedMessagesCli::run()`, `Bus\RecurringCommandCli::run()` and
  `Logging\DebugLogCli::run()` (from a CLI script), the
  `Runtime\HostCallback` wrappers, the `Privacy\PrivacyProvider` delegate and
  the static constructors of value objects.

The state behind them is per plugin, inside the kernel instance, or one of the
categories the framework allows: a registration seam the composition root
writes and a cache of immutable host data
(`tests/Architecture/SupportHoldsNoStateTest.php` holds the `Support/` list).

**Laravel names.** A name that Laravel also uses does what Laravel does, or the
difference is written here:

- `Kernel::swap()` works like Laravel's `Facade::swap()`: the resolutions after
  it return the new instance, and an object that already received the service
  by injection keeps the original. It rebinds only a facade accessor.
- `Kernel::handle()` is not Laravel's `Kernel::handle(Request)`: it takes the
  plugin entry script, builds the request itself, emits the response and
  terminates. `handleRequest(Request)` returns the `Response`, as Laravel's does.
- `Kernel::dispatch()` dispatches an event through Symfony's event dispatcher;
  it does not queue a job, as Laravel's `dispatch()` helper does. A queued
  command goes through the Messenger bus.
- `Kernel::request()` builds the request from PHP's globals with the host of
  `$CFG->wwwroot`; it is not Laravel's `request()` helper, which returns the
  current request.
- `Kernel::get()` reads only the public ids of the container (the facade
  accessors and the ids tagged `middag.host_entry`); Laravel's container
  resolves any binding.

## Versioning

The support rules of the `middag-php-*` version family (lifecycle, what a
patch, minor and major may carry, the supported surface and the compatibility
matrix) are on
[Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).
The platform and the CI jobs, the version-family check included, are on
[Platform](https://docs.middag.dev/libraries/reference/platform).

What applies in this repository:

- Releases are cut only by
  [release-please](https://github.com/googleapis/release-please) from
  [Conventional Commits](https://www.conventionalcommits.org/). There are no
  manual tags.
- **Support starts at `2.0.0`**, the first supported release.
  [`UPGRADING.md`](UPGRADING.md) starts there too.
- **From `2.0.0`:** the open-source `middag-php-*` libraries
  (`ui`, `framework`, `moodle`, `wordpress` and the `demo-standalone` example)
  share only the MAJOR version. The MINOR is per library, and so is the PATCH:
  the maintainers open and close each repository's `2.N` release window, and a
  `feat:` commit needs that window open (or a MAJOR window). Each library
  requires its siblings with `^2.N`, where `N` is the lowest MINOR it needs.
  Require each package you import with `^2.0`, or with the MINOR whose
  features you use. A PATCH carries fixes only. A MINOR carries additive `@api`
  changes. A MAJOR carries breaking `@api` changes, following
  [Deprecation](#deprecation). The one rare exception is in
  [Extending](#extending). The one normative copy of the family policy is
  [Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).
- **The result is part of the promise,** as the name and the shape of a type
  are: what a piece answers, its default, what it saves, and what it refuses or
  accepts. The words of a message, the speed and a new field are not.
- **An improvement that changes a result arrives turned off,** in a MINOR, and
  the release note says how to turn it on. It becomes the default only in a
  MAJOR. What only adds needs no option. A limit that is written here is the
  result of today, so to lift it is an improvement.
- **The correction of a defect or of a security failure does not wait.** It
  holds for everybody at once, and the release note says it. A security failure
  never waits, also when it was a written limit.
- These rules restate the normative [Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility) and [Platform](https://docs.middag.dev/libraries/reference/platform) pages; where they differ, the hub pages win.
- **Support follows upstream.** Symfony support follows upstream: a Symfony line is supported while Symfony maintains it. The Symfony range does not narrow within `2.x`: a Symfony 8.x minor line that Symfony no longer maintains stays installable from the range, but it is unsupported and CI does not run it. The Moodle range follows the host rule below.
- **Dependency floors.** A platform floor (the lowest PHP version or the lowest Symfony line) rises only in a MAJOR. Support for a new PHP version or a new Symfony LTS line is added in a MINOR, once CI runs it. Any other dependency floor (the lowest version a library accepts of a dependency, sibling libraries included) rises only in a MINOR of that library, never in a PATCH.
- **Symfony types in `@api` signatures** (`Request`, `Response`, the routing and
  messenger types) are part of the contract within the declared Symfony range
  (`^7.4 || ^8.1`).
- **A Moodle release can motivate a MAJOR.** The end of PHP security support is
  not the only trigger: a Moodle release that changes an API this adapter wraps
  can motivate the next MAJOR of the open-source family. The MINOR adds the
  replacement and deprecates what the host changed, and the MAJOR removes it. A
  MINOR breaks only in the rare exception of [Extending](#extending), when there
  is no way to keep the old form.
- The supported host versions belong to this adapter. Adding a host version is a
  MINOR. Dropping a Moodle version happens at the end of Moodle security
  support (the same rule as the [README](README.md#requirements)) and is not a
  breaking change; it ships in a MINOR.
- Releases are cut by release-please from Conventional Commits. The contributor
  rules, the version check included, are in [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Behaviour

The `@api` signatures are not the whole promise: the controller bases also
carry behaviour a consumer relies on. This section says which behaviour is
supported and who guarantees it. A change to a supported behaviour follows
[Versioning](#versioning) like a signature change.

| Behaviour | Supported | Guaranteed by |
|---|---|---|
| CSRF (sesskey) | Yes | This adapter |
| Login and capability gate | Yes | This adapter, with the framework's `#[Auth]` resolution |
| Refusal responses | Yes | This adapter, with the framework's refusal table |
| Kernel entries, host emitter and native router bridge | Yes; the bridge does not stream | This adapter |
| Session and flash | Yes | This adapter, over the framework's host session contract |
| Transactions | `afterCommit()` only for the library's boundaries | Moodle's delegated transaction |
| Privacy | Delegated | This adapter's delegate, with the plugin's providers |
| Shared props | Shape only | `middag-io/ui`, which publishes the schema |
| API envelope | Yes | This adapter |
| Web service tokens | Yes, deny by default | This adapter, with Moodle's own token checks |
| Outbound HTTP client | Yes, Symfony's contract | The framework's `GuardedHttpClient`, with this adapter's destination guard over Moodle's own proxy and cURL security settings |
| Routing | Yes | This adapter, over the framework's route loader |
| Queue transport and one-envelope task | Yes | This adapter, over Moodle's adhoc queue |
| Recurring command projection | Yes | This adapter, over Moodle's cron fields |
| Failure table | The consumer's | The consumer, in its own `db/install.xml` |
| Host event bridge | In memory only | This adapter |

**Queue and schedule.** `MoodleAdhocTransport` is a complete Symfony transport over
`task_adhoc`: the DSN is `moodle-adhoc://<name>` with the option `task`, a
`DelayStamp` sets the next run time (rounded up to the cron tick) and a
`UserContextStamp` sets the task's user (an integer above zero or a decimal
string; anything else is refused, never cast). `AbstractMessengerAdhocTask` runs
one envelope through the framework's Worker, so Symfony's retry and failure
listeners are the only retry logic; the task rethrows only when the kernel fails
to boot or the send to a retry or failure transport fails, so that Moodle's fail
delay redelivers the row. A row that cannot be decoded, or whose user differs
from the task's user, is logged without its payload and completed. Failed
messages live in the table the consumer declares in its own `db/install.xml`
and passes to `MoodleBootstrap`; the compile fails when an adhoc transport is
declared without it. `ScheduledTaskProjection::row()` turns a `#[RecurringCommand]`
into the row `db/tasks.php` returns, and refuses what Moodle's cron cannot
express (`every:`, a time zone, a jitter, `transports`, six fields, macros) both
when the container compiles and when the row is built. `MoodleHostEventBridge`
lives in memory inside one process and does not reach Moodle's Hooks API or
Events API; native code uses those directly.

**Delivery is at least once.** A message can run more than once, so a handler
that charges or notifies can do it twice. A message runs again when:

- its handler throws and Symfony's retry sends it again, whatever the handler
  did before it threw;
- the process dies while the handler runs, or after it finished and before the
  row left the queue: Moodle puts the row back once its `cleanup_metadata` task
  finds it stale, an hour or more later;
- the send to the retry or failure transport fails, and Moodle's fail delay
  redelivers the row;
- a person retries a failed message with `messenger:failed:retry`.

A handler therefore needs an effect that can be repeated with the same result,
or a unique key in the database, written in the same transaction as the effect,
that refuses the second run. A call to another system needs an idempotency key
that system accepts, or a check there before the call.

When a row was lost with its process and runs again, the log has one warning, the
first time: the work may have run. It comes when the row runs again, and not when
the process dies.

The reason of a work that failed for good is in the log, and not in the table of
failures. A schedule that Moodle skips, or starts late, leaves no line: Moodle
keeps the turns and says nothing. A time zone in a declaration is refused, because the
cron of Moodle has the one of the site. A message has the user who asked for it only
when the plugin binds `MoodleUserContext`.

**Transactions.** `afterCommit()` runs its work when the transaction was opened by the
library. In one that Moodle or other code opened, its end is not seen: the work
does not run, and the log says it. Inside `transaction()`, `executeAtomic()` and
`executeGraceful()` an e-mail and a call to another system are refused with the
framework's `OutsideInTransactionException`, whoever opened the first transaction. A
message for `moodle-adhoc://` is a row in the same database: it is saved with the
transaction of Moodle and undone with it. `email_to_user()`, a client built by hand and
the writing of a file are not seen.

**Required columns.** `insert()` and an `INSERT` with its columns, through the connection
of the library, are refused when they leave out a required column of short text.
Moodle creates it with an empty default, so every database would save it empty.
An empty text that the code gives is saved. `$DB` and `DbSupport` do as Moodle does.
Not seen in a statement written by hand: a comment before the `INSERT`, the physical
name of the table, no list of columns, `DEFAULT` as the value, and `REPLACE`.

**Mail.** The framework's rules for each e-mail hold: no line break in the subject, a
plain text beside a page, and one line in the log for each one that Moodle
accepted, with the id of the message and the number of recipients. With
`$CFG->noemailever` nothing is sent, and one warning says so for each message.
The one who sends hears that it was accepted, and only the log says it was not. A
plugin counts as production in every site: `$CFG->divertallemailsto`, with its
`divertallemailsexcept`, and `$CFG->noemailever` are how a test site protects real people,
in a page and in the queue. When nobody knows how a sending ended, the exception does
not say whether to send again, and Moodle writes the `Message-ID` itself.

**Log lines.** A record of `ErrorLogLogger` and `MoodleLogger` is one line: the message
and ` [_trace={...}]` after it, which has the id of the request and stays when the
line is cut. `MoodleLogger` writes the fields between the two, as
`[name=value, other=value]`. `ErrorLogLogger`, which has no fields, writes an exception
after the trace, with its cause and its stack on lines of their own. A line break
that somebody typed is written as text. In the error log of PHP, `debugging()` of Moodle
adds its own stack, on more lines, after the line of `MoodleLogger`. A
value that cannot be read is `[unreadable]`, a file or another resource is
`[resource]`, an object that has itself inside is
`[circular]`. The origin of a line is `cli`, `web`, `rest`, `task` or `cron`, and never a network
address. A field with a name of the trace (`level`, `requestId`, `version`,
`environment`) leaves the line. A logger that the plugin binds is inside
`FailSafeLogger`, so its failure does not reach who writes. That is for one bound in the
composition, or by a compiler pass with a priority of -14 or more: a later pass, when no
logger was bound before it, registers one with no protection. A text of the plugin that
has no translation shows its key, and the log says it once for each version and language, for
the label of a field and for a text asked of the translator; a purge of all the caches makes it say them again.
The first start of a version that Moodle installed leaves the line `version_started`, and each line has the version.
With `-vv`, `messenger:failed:retry` and `messenger:failed:show` write the fields of the message as they are.

**Modules.** One whose `isEnabled()` answers false, and one that needs it, runs neither `register()` nor `boot()`. Its
handlers, scheduled tasks and routes go on, so one that has to stop them asks `isEnabled()` there. Each start
asks it again, and the log says which are off only when the container is compiled. One that needs a module that no list has fails the start.

**Reports of errors.** `SentryErrorReporter` of the framework needs `sentry/sentry`, which
brings `guzzlehttp/psr7`. Moodle has its own copy of that library, and in one process the
classes of the two can mix: the error answers of Moodle's router then break. So do not
ship `sentry/sentry` as it is in the `vendor/` of a plugin. Put its packages under a prefix of the
plugin (as PHP-Scoper does) and bind an `ErrorReporterInterface` of your own over
them, or bind one that sends the report with the HTTP client of the container.

**Scripts of a plugin.** In `RecurringCommandCli`, `DebugLogCli` and `FailedMessagesCli`, a yes or no question with
no terminal receives no, and the script ends with 3 and names the option that confirms.

**A plugin that did not start.** `Kernel::handle()`, `handleReturning()` and
`handleRequest()` answer 503 with `Retry-After`: a page for a browser, and the error
envelope for the rest. The cause is in the log and never in the answer. Outside a command,
the text of `KernelBootException` has only the class of the cause. While Moodle is
installed or updated the plugin does not start, and each call of its `Kernel` throws
that exception, in the steps of `db/upgrade.php` too. When the reports of errors are on
and have nowhere to go, the log says it once for each compile.

**Files.** `MoodledataFilesystem::write()` reads back what it wrote, and refuses contents
that are not the ones of the digest in its fourth argument.

**Routing.** `RouteLoader` decorates the framework's loader, which reads `#[Route]`
through Symfony's own attribute loader, so every argument of the attribute
works as in Symfony. A `#[Route]` that declares no `methods`, and a route
registered with `RouterInterface::register()` without its `methods` argument,
answer any method, as in Symfony; declare `methods` on a route that takes only
a `POST` or another method, and it answers `405` with `Allow` to the rest. The
loader registers no service: a controller that is not a service fails with the
framework's error. A route of a controller that belongs to another plugin
carries `_plugin_base`, the plugin's own entry point (`ajax.php` for an API
controller, `index.php` otherwise), and its URLs are generated under it.
`RouterInterface` extends Symfony's `UrlGeneratorInterface`: the router owns
one `RequestContext`, built from `$CFG->wwwroot` and never from the `Host`
header, and `generateUrl()` throws Symfony's routing exception for an unknown
route and never returns an empty string. The router is the container's
`UrlGeneratorInterface`, so `redirectToRoute()` of the controller base is the
framework's. The adapter adds no default route, no `/404` route and no global
requirement, and no argument value resolver: `#[MapRequestPayload]` and
`#[MapQueryString]` work through the framework's kernel on the plugin entry and
on the native router bridge.

**Controller bases.** `AbstractController` extends the framework's controller base
and adds the Moodle page, the forms and the enrolment check of `preHandle()`;
`redirectToRoute()`, `generateUrl()`, `redirectBack()`, the flash helpers and the
Inertia helpers are the framework's. The container comes from the service
subscriber locator of the framework: a controller built outside the container
fails with a `LogicException` that says so, and there is no `getService()`.
`AbstractApiController` extends `AbstractController` and uses the framework's
`ApiResponses`.

**Forms by class name.** `setForm()` keeps an instance as given and builds a
class name by its kind. A framework form (a `FormInterface`, such as a subclass
of the framework's `AbstractForm`) gets the `FormValidatorInterface` the
container binds, a subscribed service of the controller, when its constructor
takes one first: a required validator must be bound, an optional one is passed
when it is. The constructor may require nothing else, and the form parameters
are not passed to it. A form that needs more is declared as an argument of the
action, or passed as an instance. A `moodleform` is built as Moodle builds it,
with the form parameters as its custom data. Any other class fails with a
`coding_exception` that says how to build it. A framework form set this way is
rendered by `renderForm()`, never by `render()`, which appends only a
`moodleform`; `isFormSubmitted()`, `handleFormSubmission()`,
`processFormSubmission()` and `processFormCancel()` speak the `moodleform` API
and refuse a framework form with a `coding_exception` that says how to read
it.

**Fields of a Moodle form.** `select` and `native_select` are a list of Moodle, and
`multiselect`, `autocomplete`, `entity_picker` and `tags` are its autocomplete. A field that may stay
empty needs an option with the value `''`: without it the browser sends the first one. Two limits:

- `richtext`, `otp`, `slider` and `time` are a box of text, because Moodle's forms have no element
  that the library uses for them.
- A condition cannot read a `date`, a `datetime`, a `duration` or a `file`, which Moodle draws in more
  than one box. The form is refused when it is drawn, and the message says what to do: make the
  condition read a checkbox or a list that says the same, or draw the form with the Inertia renderer.

**CSRF.** The framework's access gate verifies the Moodle sesskey on every
request whose method is not `GET`, `HEAD` or `OPTIONS`, before the action runs.
It is on by default. A route or a class opts out with the framework's
`#[Csrf(disabled: true)]` in the concrete controller, which the gate reads as a
requirement of the decided action, on a route and on a callback alike; the
Moodle attribute `#[Sesskey]` is removed. The token is read from the `X-CSRF-Token` header,
then `X-XSRF-TOKEN`, then a `sesskey` or `_token` field of the payload or query.
A missing or wrong token is refused with a 403. The check applies only to a
caller riding a logged-in Moodle session; a caller with no session has nothing
to forge. A public API route (`requiresAuthentication()` returns false, such as
a webhook receiver) has no exemption of its own: called without a session it
passes, and called from a browser that carries a logged-in session it needs the
token like any other route.

**Login and capability.** `preHandle()` applies the login requirement and the
capabilities the route declares (`#[Auth]`) before the action, and verifies CSRF
after them. The framework resolves the scope of each capability requirement (level
and instance id) from the requirement, its definition or the `#[Auth]`
declaration, then system; a scope the adapter cannot resolve, a pair taken from
mixed sources, a level that is not a Moodle context level and a requirement
that cannot be built are denied, never skipped. A refusal is answered by
`MoodleExceptionRenderer` for the kind of request:

- A caller who is not logged in, is the guest, or has a Moodle step pending
  (a forced password change, an incomplete profile, the site policy, the
  second factor of `tool_mfa`, a "login as" bound below the system
  context): a browser request gets a 303 to the step Moodle is waiting
  for, an Inertia visit gets a 409
  with `X-Inertia-Location` set to that URL, and a request that expects JSON
  gets a 401 with `WWW-Authenticate`. The page asked for is kept in
  `$SESSION->wantsurl` as the `$CFG->wwwroot` origin plus the validated local
  path, never the host of the request.
- A missing capability is a 403 in the same three shapes.
- A route of an `AbstractApiController` always answers its refusals as JSON,
  whatever the `Accept` header, and never records a return URL: an Inertia visit
  to an API route gets the JSON 401, not the 409.

A route with no `#[Auth]` requires login, on a page and on an API controller. A
route is public only through `#[Auth(login: false)]` in the body of the concrete
controller class. With `$CFG->forcelogin` on, a public page asks for the login
and refuses the guest, as Moodle's `require_course_login()` does, while a public
route of an `AbstractApiController` stays open, as Moodle's external functions
declared `loginrequired => false` do. Access is decided by surface: a session
entry runs `require_login(null, false, null, false, true)` and refuses the
guest, the closed list of Moodle refusal codes and a pending `tool_mfa` factor;
a token counts only on an entry without Moodle cookies, only for the plugin's
own main request, and only for an external service the consumer lists; a web
service entry is stateless and authenticates once. The starting `$USER` and
`$SESSION` are restored after each check. The answer is kept per main request
and user id.

The access gate is the framework's and reads `#[Auth]` on every controller the
plugin's kernel dispatches, so a consumer's own implementation of
`MoodleControllerInterface` gets the same decision.

**Controller lifecycle.** For each request the kernel calls `setContainer()`,
then `setRequest()`, then `beginRoute()`, then forwards the route's `#[Auth]`
flags, then calls `preHandle()`, then the action; a page
action calls `handle()` when it renders. One controller instance may serve
several requests (a container that shares it, a long-lived process). Binding it
to another `Request` object, and every route the kernel starts on it, restore
its per-request state to the baseline: the login, capability and CSRF flags,
the handled mark, the form, the context and the page settings. The baseline is
the state when the controller is first bound to a request: the property
defaults plus what the constructor, or a setter called before that first bind,
set. `preHandle()` then runs `configureRoute()` and every check again; outside
a kernel dispatch it skips them only for the `Request` object it already
passed. On an `AbstractApiController` the public-route mark and the web
service token authentication are cleared too. A controller used without
`setRequest()` is checked against the request PHP is answering, never against
no request. A route's flags belong in `configureRoute()`
or the route attributes. A subclass that keeps its own per-request state in
properties clears it by extending the protected `resetRequestState()` hook and
calling the parent; a `setRequest()` override that sets flags before the parent
call loses them to the reset. A subclass must not redeclare a restored property
as typed with no default: the first bind fails reading it. `beginRoute()` is
`@internal`. Calling `handle()` directly, outside a kernel dispatch and
without `preHandle()`, applies the login and capability flags but not the CSRF
check or the API authentication, as before.

**Server errors.** Symfony's `ErrorListener` writes the one log line of a failed
request, with the trace (frames only, no argument values), through
`FailSafeLogger(RedactingLogger(inner))`: a record never reaches the logger with
a secret and a failing logger never changes the response. `inner` is the PSR-3
logger the container binds; when that is `Logging\MoodleLogger`, whose
`debugging()` call would print the message and its trace into the error
response, it is the PHP error log instead. `Http\MoodleExceptionRenderer` writes
no log line. The level follows Symfony's order: an entry of
`middag.exceptions_mapping`, then the nearest `#[WithLogLevel]`, then `critical`
for a failure without a status or with 500 or more, `error` below that;
Moodle's `required_capability_exception` (403) and `require_login_exception`
(401) are mapped to `notice`. The default error page shows the exception and its
trace only when Moodle displays developer debugging (`debugdisplay` on and the
debug level at `DEBUG_DEVELOPER`).

**Messenger logs.** Symfony's send and handle middleware log every dispatch
at INFO ("Sending message ...", "Message ... handled by ..."), and the worker
of an adhoc task logs each handled message and its stop at INFO. On Moodle the
logger of those middleware and of the worker factory is wrapped in a filter
that forwards only WARNING and above to the PSR-3 logger the container binds,
so none of these lines reaches `Logging\MoodleLogger` and its `debugging()`
call: no line per message on a page with developer debugging, and no
"Unexpected debugging() call" in a PHPUnit test that dispatches or runs an
adhoc task. The retry and failure-transport listeners stay outside the filter
and reach the container logger as they log: a retry at warning, a message
removed after its last retry at critical, and a move to the failure transport
at info (on `MoodleLogger`, `DEBUG_DEVELOPER`).

**Shared props.** The props the adapter shares with every Inertia page (`auth`,
`theme`, `flash`, `errors`, `csrfToken`, `locale`, `scope`, `navigation`) follow
the `shared-props.json` schema published by `middag-io/ui`
(`schema/shared-props.json`). The schema is the contract; the adapter
(`InertiaSharedProps`, `@internal`) fills it from Moodle and does not promise a
value beyond that shape. `csrfToken` is the Moodle sesskey, to send back as
`X-CSRF-Token`. `navigation` comes from the `NavigationRegistryInterface`
(`middag-io/ui`) the consumer binds in its container; no library ships one, and
without it the prop is an empty tree. `auth` carries the Moodle user and the
capabilities of the plugin's map the user holds; Moodle's notification queue is
merged into `flash`. The host props come from one private provider service per
plugin (`InertiaSharedProps`, a `SharedPropsProviderInterface` tagged
`middag.inertia.shared_props`), which the framework's `InertiaRequestListener`
calls on the main request; it never returns the framework's reserved keys
`flash`, `errors` and `csrfToken`, and its costly values (`auth`, `navigation`)
are closures resolved after the gate.

**Validation keys.** The framework's `ViolationKeyMap` is a private service under
its class id in every plugin container; a plugin swaps it by redefining that
id in its composition root. The adapter keeps the framework's default table.

**Facade slot.** A plugin's facade base must declare its own slot:
`AbstractFacade::slotOf()` of the base answers the base itself, never the
default slot, or the first boot fails with a `LogicException` before anything is
built or bound. The plugin's composition calls
`FrameworkDefaults::register($builder, $facades, false)`, so the framework hands
it no `HookFacade` on the default slot.

**API envelope.** `AbstractApiController` answers JSON only. A success carries
`success: true` and the payload (a non-array value is wrapped as `data`), unless
the payload sets `success` itself. An error from `errorResponse()`, `notFound()`,
`forbidden()` or `unauthorized()` is the framework's envelope, written by its
`ApiResponses` trait: `success: false`, `error` (the code of the status) and
`message`, plus `debug` only on a 5xx of a request marked as debug. There is no
`error_code` member. A client that asks for `application/problem+json` (RFC 9457)
gets the framework's problem document instead of the envelope, for an error
raised outside the controller too; a validation failure carries the framework's
error list in both. A refusal raised by the gate is rendered as in the JSON case
above.

**Web service tokens.** A token authenticates an API request only on an entry
point that runs without Moodle cookies (`NO_MOODLE_COOKIES`), through Moodle's own
token authentication, and only when the token belongs to an external service the
consumer lists in `acceptedTokenServices()`. The list is empty by default, so
no token is accepted until the consumer declares its services (deny by default).
A request authenticated by a token is exempt from the CSRF check; a request on a
Moodle session is not.

**Outbound HTTP client.** The contract is Symfony's
`Symfony\Contracts\HttpClient\HttpClientInterface`. `MoodleBootstrap::configure()`
binds it to the framework's `GuardedHttpClient` over Symfony's client, with
the library's destination guard (`@internal`; a plugin that needs another
policy writes its own `DestinationGuardInterface` and its own binding), and
binds PSR-18's `Psr\Http\Client\ClientInterface` to
`HttpClientFactory::createPsr18()` over it (Symfony's `Psr18Client`). Type-hint
one of the two interfaces; the library has no client class of its own. The
client sends Moodle's bot user agent, with a 30-second idle timeout and TLS
peer and host verification.

- **Destination check on every hop.** `GuardedHttpClient` follows redirects
  itself and asks the guard before the first request and before every hop. Only
  `http` and `https` URLs with a host are sent. The guard asks Moodle's
  `\core\files\curl_security_helper` (`$CFG->curlsecurityblockedhosts` and
  `$CFG->curlsecurityallowedports`), then the helper of every plugin that
  returns one from its `curl_security_helper` callback. A URL any of them
  blocks, or a plugin helper that throws, is refused. An address that is not
  public (loopback, private, link-local, metadata, in IPv4 and in IPv6) is
  refused too, also when the list of the site does not have it.
- **An internal host.** A plugin that reaches one binds a client of its own that
  names it, `HttpClientFactory::create(internalHost: 'erp.test')`. The client
  of this adapter has no setting for it.
- **One attempt.** The client never repeats a call. A plugin that wants another
  attempt wraps the client, or binds one of `HttpClientFactory::create()`.
- **Not inside a transaction.** Inside `transaction()`, `executeAtomic()` and
  `executeGraceful()` a call is refused, as an e-mail is (see **Transactions**).
- **Address pinning.** The connection goes to the address that was checked:
  the first address the helper reports for the host (`get_resolve_info()`), or,
  when it reports none, the first address of one DNS answer whose every address
  passes the helper as a literal URL. It is pinned through Symfony's `resolve`
  option, so DNS is not asked again; a caller's `resolve` option never reaches
  the transport. The address the transport reports it connected to
  (`primary_ip`) must be the one checked for that host.
- **Proxy.** `$CFG->proxyhost`, `proxyport`, `proxyuser` and `proxypassword`
  (user and password URL-encoded). `proxytype` exactly `SOCKS5`, as Moodle
  compares it, selects a `socks5h://` proxy and any other value an HTTP proxy,
  so the proxy always resolves the destination name. With credentials, curl
  offers Basic and NTLM proxy authentication (`CURLOPT_PROXYAUTH`), as Moodle's
  own `curl` class does; a transport other than curl sends Basic only. An
  `extra.curl` option passed on a request replaces the default one, so that
  request loses NTLM. For a proxied URL the guard checks
  the URL on every hop but pins nothing, and accepts on connect only the proxy's
  own address; the proxy must block private destinations itself for what a URL
  check cannot see. The guard and the client read the same settings, and where
  they would disagree about a URL the request is refused. The proxy variables
  of the environment are not used.
- **Proxy bypass.** `$CFG->proxybypass` becomes the client's `no_proxy`, matched
  the way the transport matches it, not the way Moodle's `is_proxybypass()`
  does: an entry matches the host and every subdomain (`corp.example` also
  bypasses `evil.corp.example`), `*.corp.example` also covers `corp.example`,
  and `*` matches every host. A subnet entry (`10.0.0.0/8`) is dropped, so such
  a URL goes through the proxy. A bypassed URL gets the full rules: pin and
  connected-address check.
- **Redirects.** Symfony's rules, applied by `GuardedHttpClient` up to
  `max_redirects` (20 by default): a 303, or a 301 or 302 answering a `POST`,
  becomes a body-less `GET`. A 307 or 308 keeps the method and the body, and goes
  on only within the same scheme, host and port: to another, a write, or a call
  with a body, stops, because the first server had it and nobody knows whether
  it was done (`UnknownOutcomeException::isCauseOf()`). The caller that accepts
  another address names it in `['extra' => ['redirect_origins' => [...]]]`.
  `Authorization` and `Cookie` (and the `auth_*` options)
  do not leave the original scheme, host and port, other headers do. A hop from
  `https` to `http` is followed. Every hop passes the destination check.
- **Time.** `max_duration` bounds the whole call: the redirect hops of one call
  share one budget.
- **Failures.** A refused destination throws
  `Middag\Moodle\Exception\MoodleTransportException` (on a redirect hop,
  wrapped by Symfony as the previous exception of its `TransportException`);
  both are `TransportExceptionInterface`, like a transport failure. A status of
  400 or above throws `ClientException` or `ServerException` when the content
  or status is read, unless the caller passes `getContent(false)`. No call
  returns `null` or a decoded error body. Through the PSR-18 view a refusal is
  a `ClientExceptionInterface`.

## Security guarantees

Each guarantee is part of the contract: breaking it is a breaking change, even
with no signature change. Each names the surface where it holds and the test
that fails when it stops holding. `tests/Tooling/SecurityGuaranteeIndexTest.php`
fails when a test named here is renamed or removed.

| Guarantee | Where it holds | Test |
|---|---|---|
| A route without `#[Auth]` requires a logged-in user; the guest is not logged in; a route is public only through `#[Auth(login: false)]` in the concrete controller | Page and API controllers dispatched by the plugin's kernel | `tests/Http/Security/AccessThroughKernelTest.php::anUndeclaredRouteRequiresLoginOnPageAndApi`, `tests/Conformance/MoodleAccessConformanceTest.php::aGuestUserIsNotAuthenticated`, `tests/Http/Security/PublicRouteOptOutTest.php::onlyTheConcreteBodyPublishesARoute` |
| `#[Auth]` is never ignored: a composition without the authenticator fails the boot | The plugin's container | `tests/Runtime/MoodleBootstrapAccessWiringTest.php::aCompositionWithoutTheAuthenticatorFailsTheBoot` |
| A request with an unsafe method on a logged-in Moodle session needs the sesskey; a token request is exempt | Every route of the plugin's kernel | `tests/Http/Security/AccessThroughKernelTest.php::aRefusedSesskeyIs403CsrfTokenMismatch`, `tests/Http/Security/AccessThroughKernelTest.php::aStatelessPostWithTheCapabilityNeedsNoSesskey` |
| No action, route middleware or argument resolver runs before login, capability and CSRF are decided | The plugin's kernel | `tests/Http/KernelListenerOrderTest.php::noStepRunsBeforeTheGate`, `tests/Http/Security/AccessThroughKernelTest.php::aRefusedRequestSkipsMiddlewareArgumentsAndAction` |
| A capability the host does not know, a checker that throws and a requirement with mixed scope sources deny | The capability checker and the access gate | `tests/Http/Security/UnknownCapabilityDeniesTest.php::aCapabilityTheHostDoesNotKnowIsDenied`, `tests/Http/Security/UnknownCapabilityDeniesTest.php::aCheckerThatThrowsDenies`, `tests/Http/Security/UnknownCapabilityDeniesTest.php::aRequirementWithMixedScopeSourcesIsDenied` |
| An error response carries no internal detail unless Moodle shows developer debugging | Error responses of the plugin's kernel | `tests/Http/KernelDebugErrorBodyTest.php::withoutDebugDisplayTheBodyIsTheStatusTextOnly`, `tests/Http/KernelDebugErrorBodyTest.php::aFourHundredNeverCarriesTheDebugMember` |
| The Inertia mount markup escapes the app id; the page object is the framework's, hex-escaped | The HTML bootstrap inside Moodle's layout | `tests/Http/Inertia/MoodleInertiaBootstrapAppIdTest.php::aHostileIdIsEscapedInBothAttributes` |
| The `XSRF-TOKEN` cookie is `Secure` when `$CFG->wwwroot` is HTTPS or `$CFG->sslproxy` is on; a response that carries it is `private` | Responses of the plugin's kernel | `tests/Http/Security/XsrfCookieTest.php::secureFollowsWwwrootAndSslproxy`, `tests/Http/Security/XsrfCookieTest.php::aPublicResponseThatSharesTheTokenLeavesPrivate` |
| The queue never builds a class a row names unless it is a command, never unserializes, and keeps only the stamps of a closed list | `MoodleAdhocTransport` and `AbstractMessengerAdhocTask` | `tests/Bus/AbstractMessengerAdhocTaskDecodeFailureTest.php::anUndecodableRowIsLoggedWithoutPayloadAndTheTaskDoesNotRethrow`, `tests/Bus/MoodleAdhocTransportPayloadTest.php::onlyTheStampsOfTheClosedListSurvive` |
| The outbound HTTP client refuses what Moodle's cURL security refuses, on the first request and on every redirect hop; another policy is an explicit binding of the plugin | The container's `HttpClientInterface` and its PSR-18 view | `tests/Http/Client/MoodleHttpClientBindingTest.php::theContainerBindsGuardedHttpClientAndItsPsr18View`, `tests/Http/Client/MoodleDestinationGuardTest.php::aUrlBlockedByMoodleIsRefusedOnEveryRedirectHop` |
| The outbound HTTP client refuses an address that is not public, also when the list of the site does not have it | The container's `HttpClientInterface` and its PSR-18 view | `tests/Http/Client/MoodleDestinationGuardTest.php::anAddressThatIsNotPublicIsRefusedWhateverTheListOfTheSiteSays` |
| A plugin that did not start says nothing about the cause in the page | `Kernel::handle()`, `handleReturning()` and `handleRequest()` | `tests/Exception/KernelBootExceptionTest.php::onlyACommandReadsTheCauseInTheText`, `tests/Runtime/KernelHandleTest.php::aPluginThatDoesNotStartAnswers503AndSaysNothingOfTheCause` |
| A line of the log has no network address of who asked | `MoodleOriginResolver` | `tests/Logging/MoodleOriginResolverCoverageTest.php::theNetworkAddressOfWhoAskedIsNeverInTheLine` |
| A logged failure carries no argument values and no context value outside the message | The error log line of a failed request | `tests/Logging/ErrorLogLoggerTraceTest.php::theTraceHasNoArgumentValuesAndNothingIsEchoedToThePage` |
| The filesystem refuses a path that leaves its root, a `..` segment and a NUL byte | `MoodledataFilesystem` | `tests/Filesystem/MoodledataFilesystemTest.php::escapingTheJailIsRejected`, `tests/Filesystem/MoodledataFilesystemTest.php::rejectsParentDirectoryTraversalInTheSubdirectory`, `tests/Filesystem/MoodledataFilesystemTest.php::rejectsANullByteInTheSubdirectory` |

The context of a log record reaches the logger the container binds only through
the framework's `RedactingLogger`, which redacts secrets by key; that guarantee
and its test are the framework's.

**Not included.** The adapter does not provide these; Moodle or the plugin
does:

- checks on SQL the caller writes: the values of `DbSupport` and of the
  connection's `execute()` go as Moodle placeholders, and the identifiers in
  that SQL are the caller's;
- the session cookie, its flags, the session id at login and the logout: Moodle
  owns the session (`MoodleSessionStorage` never changes the id);
- validation of input beyond what the framework's `#[MapRequestPayload]`,
  `#[MapQueryString]` and form requests declare;
- rate limiting, trusted proxies (Moodle's `reverseproxy` and `sslproxy`
  settings), clickjacking, CSP and `nosniff` headers (Moodle's), validation of
  uploaded files and a password policy (Moodle's).

## Works like Symfony

The adapter runs the framework's kernel, which is Symfony's `HttpKernel`, the
Symfony container, router, Messenger, session and mailer, so a Symfony developer
can predict it. A type with no stability tag is `@internal`. Where the adapter
differs, the difference comes from Moodle, and each is listed here with its
reason:

| Exception | What differs | Why |
|---|---|---|
| Response emission | `MoodleResponseEmitter` sends the first value of each header with replace and the rest appended, always appends `Set-Cookie`, keeps the `no-store` and protective headers Moodle queued, and never calls `send()`, `fastcgi_finish_request()` or `flush()` | Moodle has already queued headers and owns the end of the request |
| Native router bridge | A route served through Moodle's own router (Moodle 5.1 and later) does not stream: a `StreamedResponse` is buffered and a `BinaryFileResponse` is read from the file | Moodle's router needs a PSR-7 response; the plugin entry streams |
| Session | `MoodleSessionStorage` never saves, never changes the session id and never sets a save handler; `regenerate()`, `setId()` and `setName()` throw. Each plugin's bags live under its own keys | Moodle owns the session id, its table and its lock |
| Cache | `cache.app` is a `MoodleMucAdapter` over a MUC area the plugin declares in its own `db/caches.php`; there is no filesystem default and no fallback to memory | Moodle's cache stores are configured by the site through MUC |
| Mail | `MoodleMailTransport` sends one `email_to_user()` per To recipient and refuses, before sending, Cc, Bcc, an envelope-only recipient, more than one attachment, an attachment outside the dataroot and temp directories, a `cid:` part, and more than one From or Reply-To | `email_to_user()` takes one recipient, one attachment from a Moodle directory and one sender |
| Route entry point | A route of a controller that belongs to another plugin carries `_plugin_base` (`ajax.php` for an API controller, `index.php` otherwise), and its URLs are generated under it | Each Moodle plugin is reached through its own entry files |
| Facade slot | A plugin's facade base answers its own slot from `facadeSlot()`, and the first boot fails when it answers the default slot | Several plugins share one PHP process on a Moodle site |
| Recurring commands | A `#[RecurringCommand]` is projected to a `db/tasks.php` row; `every:`, a time zone, a jitter, `transports`, a seconds field and macros are refused when the container compiles and when the row is built | Moodle's cron has five clock fields, one time zone and one schedule per task class |
| Request origin | The request's host and port come from `$CFG->wwwroot`, never from the `Host` header, and no trusted proxy or host is configured | Moodle builds every URL from `wwwroot` |

## Capabilities

The answers this adapter gives to the questions of the framework's conformance
kit:

| Question | Answer | Where |
|---|---|---|
| `supportsRegenerate()` | `false`: `regenerate()`, `invalidate()` and `migrate()` throw before any change | `Http\Session\MoodleSessionStorage` |
| `supportsSave()` | `false`: Moodle writes the session | `Http\Session\MoodleSessionStorage` |
| `honoursTokenId()` | `false`: Moodle keeps one sesskey per session, whatever the token id | the sesskey verifier |
| `persistsAcrossInstances()` | `true`: a value saved through one adapter is read through another over the same MUC area | `Cache\MoodleMucAdapter` |
| `supports(Capability)` | `Transactions`, `Streaming`, `JsonWhere` and `RowLock`: yes. `Returning` and `SchemaDiff`: no. `Upsert`: yes on the families the dialect writes an idiom for (postgres, the mysql family, mssql) | the connection adapter |

## Enum evolution

Whether an enum can grow in a MINOR depends on what happens to a value the
consumer does not know. This mirrors the policy in
[`middag-io/ui` `API-STABILITY.md`](https://github.com/middag-io/middag-php-ui/blob/main/API-STABILITY.md#enum-evolution-on-the-wire).

- **Control enums** drive behavior and reject an unknown value instead of
  guessing. Adding a case to one is a **MAJOR** change.
- **Open or presentational enums** reach a consumer that falls back safely on a
  value it does not know. Adding a case to one is a **MINOR** change.
- Removing or renaming a case is always a **MAJOR** change, for both kinds.

The `@api` enums of this adapter are PHP-side value sets that mirror Moodle
constants, and each one is a control enum: a new case follows a new Moodle
constant and ships in a MAJOR. A new enum is classified by this rule when it is
added, and listed here.

| Enum | Kind |
|---|---|
| `Domain\Completion\Enum\CompletionState` | control |
| `Domain\Completion\Enum\CompletionTracking` | control |
| `Domain\Context\Enum\ContextLevel` | control |
| `Domain\Course\Enum\CourseVisibility` | control |
| `Domain\Enrolment\Enum\EnrolmentStatus` | control |
| `Domain\Event\Enum\EventEdulevel` | control |
| `Domain\Grade\Enum\GradeDisplayType` | control |
| `Domain\Grade\Enum\GradeType` | control |
| `Domain\Group\Enum\GroupMode` | control |
| `Domain\Message\Enum\MessageOutputType` | control |
| `Domain\Message\Enum\MessagePermission` | control |
| `Domain\Platform\Enum\CacheMode` | control |
| `Domain\Platform\Enum\CheckResultStatus` | control |
| `Domain\Platform\Enum\CheckType` | control |
| `Domain\Role\Enum\RoleArchetype` | control |
| `Domain\Task\Enum\TaskRunState` | control |
| `Domain\User\Enum\UserVisibility` | control |
| `Security\Enum\CapabilityRisk` | control |
| `Security\Enum\CapabilityType` | control |
| `Settings\Enum\SettingType` | control |
| `Shared\Enum\TextFormat` | control |

## Deprecation

A removal or incompatible change of an `@api` element ships only in a MAJOR,
apart from the one rare exception of [Extending](#extending).
Where possible it is announced first in a MINOR of the current MAJOR: the
element carries `@deprecated` naming its replacement, the changelog lists it,
and code that still runs emits an `E_USER_DEPRECATED` notice where PHP can raise
one. A change that cannot be deprecated in place, such as a new abstract method
on an interface or a changed signature, ships in a MAJOR with an entry in
`UPGRADING.md`.

The CI reports the breaks of the `@api` elements against the latest tag
(`bc-report`, roave/backward-compatibility-check). The Moodle core classes that
the adapter's `@api` classes extend are located through the Moodle stubs of the
development dependencies, so those subclasses are compared like any other.

## Support

Fixes go to the latest MINOR of the current MAJOR, as PATCH releases. What a
previous MAJOR receives after the next one ships, and for how long, is in
[Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).
Support starts at `2.0.0`.

## The public surface

Every type tagged `@api` in `src/`, by namespace. `tests/Tooling/ApiStabilityListTest.php` fails when this list and the tags in `src/` differ.

### Bus

- `Middag\Moodle\Bus\AbstractMessengerAdhocTask`
- `Middag\Moodle\Bus\AbstractRecurringCommandTask`
- `Middag\Moodle\Bus\FailedMessagesCli`
- `Middag\Moodle\Bus\MoodleAdhocTransport`
- `Middag\Moodle\Bus\MoodleFailureTransport`
- `Middag\Moodle\Bus\MoodleHostEventBridge`
- `Middag\Moodle\Bus\MoodleUserContext`
- `Middag\Moodle\Bus\RecurringCommandCli`
- `Middag\Moodle\Bus\ScheduledTaskProjection`

`MoodleFailureTransport` is `@api` with its constructor, as a Symfony transport is:
`new MoodleFailureTransport($table)` takes the table name without the Moodle
prefix, and an optional serializer (default `CommandSerializer`) and logger. It
reads `$DB` at call time, so a consumer builds it outside the kernel, for
example in `db/upgrade.php`, to move or list failed messages.

**The failure table is a store of data.** Each row keeps the whole content of the
failed message until somebody retries or removes it. The library runs no
retention, and the plugin's privacy provider does not reach the table by itself.
The plugin has three duties:

- **Ids only.** A message carries ids, never personal data or a secret.
- **Retention.** The plugin decides how long a row stays, and removes older rows
  in a scheduled task of its own, over `timecreated`.
- **Privacy.** When a payload identifies a person, an id included, the plugin
  includes the table in its privacy provider.

`MoodleFailureTransportFactory`, which `MoodleBootstrap` registers when it is
given a failure table, implements the framework's
`DurableFailureTransportFactoryInterface` with the scheme `moodle-failed://`.
The compile check accepts as the failure transport of a `moodle-adhoc://`
transport any transport whose factory implements that contract, so a plugin
may keep its failures elsewhere than in the table (MDL-027 item 32).

### Cache

- `Middag\Moodle\Cache\MoodleMucAdapter`

`MoodleMucAdapter` is a `final` Symfony cache adapter over a Moodle MUC area.
The component and the area are mandatory constructor arguments; without them,
or for an area that is not defined, it throws `MoodleConfigurationException`
and never falls back to memory. The TTL is per item, stored with the value.
`clear()` purges the area, or bumps the version when the adapter has a
versioned namespace. A clearing that the store of Moodle did not do answers
`false`, with the cause in the log; MDL-028 has what is not seen. Wrap it in `Psr16Cache` for a PSR-16 view. `configure()`
binds no cache adapter, because the adapter needs the plugin's own component and
MUC area: the composition root defines `cache.app` as `MoodleMucAdapter(component, area)`
after the bootstrap configuration and declares the area in its own `db/caches.php`.

### Database

- `Middag\Moodle\Database\Schema\XmldbSchemaAdapter`
- `Middag\Moodle\Database\TransactionManager`

### Definition

- `Middag\Moodle\Definition\CacheDefinition`
- `Middag\Moodle\Definition\CapabilityDefinition`
- `Middag\Moodle\Definition\CheckDefinition`
- `Middag\Moodle\Definition\Contract\DefinitionInterface`
- `Middag\Moodle\Definition\EventDefinition`
- `Middag\Moodle\Definition\FileAreaDefinition`
- `Middag\Moodle\Definition\HookDefinition`
- `Middag\Moodle\Definition\LangDefinition`
- `Middag\Moodle\Definition\MessageDefinition`
- `Middag\Moodle\Definition\ServiceDefinition`
- `Middag\Moodle\Definition\WebServiceDefinition`

### Domain

- `Middag\Moodle\Domain\AbstractMoodleEntity`
- `Middag\Moodle\Domain\Calendar\CalendarEventDto`
- `Middag\Moodle\Domain\Completion\Completion`
- `Middag\Moodle\Domain\Completion\CompletionCriteriaDto`
- `Middag\Moodle\Domain\Completion\CompletionProgressDto`
- `Middag\Moodle\Domain\Completion\CourseCompletion`
- `Middag\Moodle\Domain\Completion\Enum\CompletionState`
- `Middag\Moodle\Domain\Completion\Enum\CompletionTracking`
- `Middag\Moodle\Domain\Context\Context`
- `Middag\Moodle\Domain\Context\Enum\ContextLevel`
- `Middag\Moodle\Domain\Course\Category`
- `Middag\Moodle\Domain\Course\Course`
- `Middag\Moodle\Domain\Course\CourseModule`
- `Middag\Moodle\Domain\Course\Enum\CourseVisibility`
- `Middag\Moodle\Domain\Enrolment\Contract\EnrolmentServiceInterface`
- `Middag\Moodle\Domain\Enrolment\Enrol`
- `Middag\Moodle\Domain\Enrolment\EnrolmentDto`
- `Middag\Moodle\Domain\Enrolment\EnrolmentService`
- `Middag\Moodle\Domain\Enrolment\Enum\EnrolmentStatus`
- `Middag\Moodle\Domain\Enrolment\UserEnrolment`
- `Middag\Moodle\Domain\Event\Attribute\MoodleEvent`
- `Middag\Moodle\Domain\Event\Enum\EventEdulevel`
- `Middag\Moodle\Domain\Event\EventDto`
- `Middag\Moodle\Domain\File\Contract\FileAreaHandlerInterface`
- `Middag\Moodle\Domain\File\Contract\FileServiceInterface`
- `Middag\Moodle\Domain\File\FileReference`
- `Middag\Moodle\Domain\File\FileService`
- `Middag\Moodle\Domain\File\StoredFile`
- `Middag\Moodle\Domain\Grade\Enum\GradeDisplayType`
- `Middag\Moodle\Domain\Grade\Enum\GradeType`
- `Middag\Moodle\Domain\Grade\Grade`
- `Middag\Moodle\Domain\Grade\GradeItem`
- `Middag\Moodle\Domain\Group\Cohort`
- `Middag\Moodle\Domain\Group\CohortMemberDto`
- `Middag\Moodle\Domain\Group\Contract\GroupServiceInterface`
- `Middag\Moodle\Domain\Group\Enum\GroupMode`
- `Middag\Moodle\Domain\Group\Group`
- `Middag\Moodle\Domain\Group\GroupMemberDto`
- `Middag\Moodle\Domain\Group\GroupService`
- `Middag\Moodle\Domain\Message\Contract\MessageServiceInterface`
- `Middag\Moodle\Domain\Message\Enum\MessageOutputType`
- `Middag\Moodle\Domain\Message\Enum\MessagePermission`
- `Middag\Moodle\Domain\Message\MessageService`
- `Middag\Moodle\Domain\Message\NotificationDto`
- `Middag\Moodle\Domain\Platform\CheckResultDto`
- `Middag\Moodle\Domain\Platform\Contract\PlatformServiceInterface`
- `Middag\Moodle\Domain\Platform\Enum\CacheMode`
- `Middag\Moodle\Domain\Platform\Enum\CheckResultStatus`
- `Middag\Moodle\Domain\Platform\Enum\CheckType`
- `Middag\Moodle\Domain\Platform\Frankenstyle`
- `Middag\Moodle\Domain\Platform\MoodleVersion`
- `Middag\Moodle\Domain\Platform\PlatformService`
- `Middag\Moodle\Domain\Platform\PluginDto`
- `Middag\Moodle\Domain\Platform\SiteInfoDto`
- `Middag\Moodle\Domain\Role\Enum\RoleArchetype`
- `Middag\Moodle\Domain\Role\Role`
- `Middag\Moodle\Domain\Role\RoleAssignment`
- `Middag\Moodle\Domain\Task\AdhocService`
- `Middag\Moodle\Domain\Task\AdhocTaskDto`
- `Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface`
- `Middag\Moodle\Domain\Task\Contract\ScheduledServiceInterface`
- `Middag\Moodle\Domain\Task\Enum\TaskRunState`
- `Middag\Moodle\Domain\Task\RunningTaskDto`
- `Middag\Moodle\Domain\Task\ScheduledService`
- `Middag\Moodle\Domain\Task\ScheduledTaskDto`
- `Middag\Moodle\Domain\Task\TaskSummaryDto`
- `Middag\Moodle\Domain\User\Contract\UserServiceInterface`
- `Middag\Moodle\Domain\User\Enum\UserVisibility`
- `Middag\Moodle\Domain\User\User`
- `Middag\Moodle\Domain\User\UserProfileField`
- `Middag\Moodle\Domain\User\UserProfileFieldDataDto`
- `Middag\Moodle\Domain\User\UserService`

### Exception

- `Middag\Moodle\Exception\EmailNotSentException`
- `Middag\Moodle\Exception\KernelBootException`
- `Middag\Moodle\Exception\LoginAsDispatchException`
- `Middag\Moodle\Exception\MoodleAdapterException`
- `Middag\Moodle\Exception\MoodleConfigurationException`
- `Middag\Moodle\Exception\MoodleTransportException`
- `Middag\Moodle\Exception\MoodleVersionException`

### Filesystem

- `Middag\Moodle\Filesystem\MoodledataFilesystem`

### Form

- `Middag\Moodle\Form\DraftFileValueMapper`

### Http

- `Middag\Moodle\Http\Contract\MoodleControllerInterface`
- `Middag\Moodle\Http\Controller\AbstractApiController`
- `Middag\Moodle\Http\Controller\AbstractController`
- `Middag\Moodle\Http\Contract\RouterInterface`
- `Middag\Moodle\Http\Routing\MoodleUrlResolver`
- `Middag\Moodle\Http\MoodleResponseEmitter`
- `Middag\Moodle\Http\Security\MoodleAuthenticator`
- `Middag\Moodle\Http\Session\MoodleSessionStorage`

**Two `@api` methods of an internal class.** `Http\Inertia\MoodleInertiaBootstrap`
is `@internal` and is not listed above: do not instantiate it, extend it or
call its other methods (`mountMarkup()` included). Two of its static methods
carry `@api` and follow [Versioning](#versioning) like the types above, their
parameter names included:

- `MoodleInertiaBootstrap::configuration(RouterInterface $router, string $component): InertiaConfiguration`
  answers the framework's `InertiaConfiguration` of the plugin `$component`:
  `bundlePath` is `amd/build/inertia_app.min.js` of the component,
  `urlGenerator` generates absolute paths through `$router`, and
  `htmlBootstrap` renders the first visit with `htmlBootstrap()` and the AMD
  entry point `{component}/inertia_app`; `version` is null and `appId` is the
  framework's default. A composition root calls it to start from the adapter's
  configuration and builds a new `InertiaConfiguration` from its fields to set
  another one, such as its own `appId`.
- `MoodleInertiaBootstrap::htmlBootstrap(string $amdModule, array $page, string $json): Response`
  renders the first visit of an Inertia page inside Moodle's page layout: it
  calls `init()` of `$amdModule` (`{component}/{module}`), adds the
  `styles/middag-app.css` and `styles/isolation.css` of that component when
  they exist, sets the system context and the request URL on a page that has
  neither, and writes the mount point and the page data element with the app
  id of `InertiaFactory::getAppId()`. The last two parameters are the first
  two that the framework passes to an `htmlBootstrap` closure; a plugin that serves a
  page from another of its AMD entry points forwards them from its own
  closure.

The rest of the Inertia integration (the shared props provider, the mount
markup, the page setup) stays internal. The `bc-report` job skips internal
classes, so `tests/Tooling/InertiaBootstrapApiMethodsTest.php` holds the two
signatures to this section and fails when another method of the class gains
the tag.

### Logging

- `Middag\Moodle\Logging\DebugLogCli`
- `Middag\Moodle\Logging\MoodleActorResolver`
- `Middag\Moodle\Logging\MoodleLogger`
- `Middag\Moodle\Logging\MoodleOriginResolver`

### Mail

No public type: a plugin asks for `MailerInterface`. What it can count on:

`MoodleMailTransport` (`@internal`) is a Symfony mailer transport over
`email_to_user()`, bound by `MoodleBootstrap::configure()` with a `MailerInterface`
over it. It sends one `email_to_user()` call per To recipient and refuses, before
anything is sent and with a `TransportException`, a Cc, a Bcc, an envelope-only
recipient, more than one attachment, an attachment from a path that contains `..`
or that lies outside `$CFG->dataroot` and `$CFG->tempdir`, a `cid:` part, and more
than one From or Reply-To address. An attachment given as data, as Symfony Mailer
accepts it, is written to a file of a new directory under Moodle's request directory
(`$CFG->localrequestdir`), attached from there and removed after the send; its file
name keeps only `[A-Za-z0-9._-]`, with no run of dots and no leading dot. The
attachment name drops any directory part. A `false` result of
`email_to_user()` throws naming the recipient and the number already delivered.

### Output

- `Middag\Moodle\Output\AbstractBlock`
- `Middag\Moodle\Output\Contract\ViewAdapterInterface`
- `Middag\Moodle\Output\MoodleRenderer`
- `Middag\Moodle\Output\NavbarService`
- `Middag\Moodle\Output\Table\UsersFilterset`
- `Middag\Moodle\Output\Table\UsersTable`

### Persistence

- `Middag\Moodle\Persistence\Query\SqlGenerator`
- `Middag\Moodle\Persistence\UpgradeHelper`
- `Middag\Moodle\Persistence\VersionTracker`

### Privacy

- `Middag\Moodle\Privacy\Contract\PrivacyProviderInterface`
- `Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface`
- `Middag\Moodle\Privacy\PrivacyProvider`

### Runtime

- `Middag\Moodle\Runtime\HostCallback`
- `Middag\Moodle\Runtime\Kernel`
- `Middag\Moodle\Runtime\Loader\FacadeLoader`
- `Middag\Moodle\Runtime\Loader\MoodleHookfileLoader`
- `Middag\Moodle\Runtime\MoodleComponentNameResolver`
- `Middag\Moodle\Runtime\MoodleBootstrap`
- `Middag\Moodle\Runtime\MoodleContainerCache`
- `Middag\Moodle\Runtime\MoodleDatarootCodeCheck`
- `Middag\Moodle\Runtime\MoodleLibraryVersionCheck`
- `Middag\Moodle\Runtime\MoodleStartCheck`
- `Middag\Moodle\Runtime\MoodleHostContext`

The base `Kernel` is abstract and keeps one instance per plugin class; its
static methods are the whole host API (`init()`, `container()`, `component()`,
`get()`, `decideForAction()`, `request()`, `dispatch()`, `swap()`, `handle()`,
`handleReturning()`, `handleRequest()`, `errorLogger()`, `resetAll()`), and a
static call on the base class throws `LogicException`. Every service is private
except the facade accessors and the ids tagged `middag.host_entry`, which only
the framework's `HostVisibilityPass` publishes; `get()` of a private id throws
`ServiceNotFoundException` naming the tag. `swap()` rebinds a facade accessor
for the resolutions after it; an object built before keeps the original.
`FacadeLoader` reads only the directories it is given under `classes/`
(default `classes/facade`). It keys each facade by the short name the class
declares; the same class found twice counts once, and two different facade
classes with the same short name make `getDefinitions()` throw
`LogicException` naming both.

**Entries.** `Kernel::handle(?string $baseUrl = null)` builds the request with
`Kernel::request($baseUrl)`, runs the plugin's `http_kernel` as the main
request, emits through `MoodleResponseEmitter` and terminates inline. A failure
of `emit()` or of `terminate()` is logged and not rethrown, because the status
and part of the body are already sent. `$baseUrl` is the plugin entry script
(`/local/example/index.php`) and goes into `SCRIPT_NAME`, `SCRIPT_FILENAME` and
`PHP_SELF`, so the router builds URLs under it. `handleReturning(?string
$baseUrl = null)` and `handleRequest(Request)` return the `Response` and
register `terminate()` with Moodle's shutdown manager. `request()` is the only
caller of `createFromGlobals()`: the scheme follows `is_https()` and the proxy
setting, and host and port come from `$CFG->wwwroot`, never from the `Host`
header. The native router bridge of Moodle 5.1 and later converts with the
PSR-7 bridge and **does not stream**: a `StreamedResponse` is buffered and a
`BinaryFileResponse` is read from the file. This is a host exception, because
Moodle's router needs a PSR-7 response; use the plugin entry for a download or
a stream.

`MoodleResponseEmitter` sends the first value of each header with replace and
the rest as appended values, always appends `Set-Cookie`, keeps a `no-store`
and the protective headers Moodle queued, sends only the body when the headers
were already sent (one warning with file and line), streams through
`sendContent()` and never calls `send()`, `fastcgi_finish_request()` or
`flush()`.

**Session and flash.** `Http\Session\MoodleSessionStorage` is the storage the
bootstrap binds for each plugin. It does not save, does not regenerate and
never calls `session_set_save_handler()`: the id and the write belong to Moodle.
`start()` and `getBag()` throw `HostSessionInactiveException` once Moodle closed
the session, and `regenerate()`, `setId()` and `setName()` throw
`HostSessionOwnedException`. Bag keys are `_middag_<component>_attributes`,
`_flashes` and `_meta`, so plugins on one site never read each other's flash.
The flash is Symfony's `FlashBag`; the messages of `\core\notification` are
merged into the `flash` prop. A response that used the session is `private`.
The flash does not survive a Moodle session reset.

**Transactions.** The connection adapter exposes Moodle's delegated transaction.
`TransactionManager::afterCommit()` runs a work after the outermost commit of a
boundary of this library; in a transaction opened directly on `$DB` it does not
run. Where to act depends on where the effect lands:

- **A queued message goes inside the transaction that writes the fact.** The
  adhoc queue is a table of the same database, so the fact and the message are
  kept together or not at all: a rollback leaves no task. Dispatched after the
  commit, the message is lost, with no trace, when the process dies in between.
  This holds for a `moodle-adhoc://` transport, not for a queue kept elsewhere.
- **The message carries ids.** The handler reads the fact by its id and ends
  with no effect if the fact is not there.
- **A mail or an HTTP call goes in `afterCommit()`, or after the outer `transaction()` returns.** Inside
  it, the effect happens even when the outer transaction rolls back. When it must
  not be lost, queue a message inside the transaction and let the handler do it.

**Privacy.** `Privacy\PrivacyProvider` is a `final`, stateless delegate. The
plugin's `classes/privacy/provider.php` passes its own `Kernel` class first to
`metadata()` and to the request methods, those of `core_user_data_provider`
and of `core_userlist_provider` (`get_users_in_context()`,
`delete_data_for_users()`); the delegate reads the plugin's
`PrivacyRepositoryInterface` and then each tagged `PrivacyProviderInterface` in
order. A throwable is logged without personal data and rethrown, so Moodle
reports the component as failed and an admin can repeat the request.

### Security

- `Middag\Moodle\Security\Enum\CapabilityRisk`
- `Middag\Moodle\Security\Enum\CapabilityType`
- `Middag\Moodle\Security\MoodleCapabilityChecker`
- `Middag\Moodle\Security\MoodleCapabilityMap`
- `Middag\Moodle\Security\ValueObject\Capability`
- `Middag\Moodle\Security\ValueObject\Sesskey`

### Settings

- `Middag\Moodle\Settings\AbstractSetting`
- `Middag\Moodle\Settings\Enum\SettingType`
- `Middag\Moodle\Settings\Page`
- `Middag\Moodle\Settings\SettingsNamingPolicy`
- `Middag\Moodle\Settings\SettingsResolver`
- `Middag\Moodle\Settings\Type\Autocomplete`
- `Middag\Moodle\Settings\Type\Checkbox`
- `Middag\Moodle\Settings\Type\Colourpicker`
- `Middag\Moodle\Settings\Type\Description`
- `Middag\Moodle\Settings\Type\Directory`
- `Middag\Moodle\Settings\Type\Duration`
- `Middag\Moodle\Settings\Type\EncryptedPassword`
- `Middag\Moodle\Settings\Type\Executable`
- `Middag\Moodle\Settings\Type\Filepath`
- `Middag\Moodle\Settings\Type\Heading`
- `Middag\Moodle\Settings\Type\Htmleditor`
- `Middag\Moodle\Settings\Type\Iplist`
- `Middag\Moodle\Settings\Type\Link`
- `Middag\Moodle\Settings\Type\Multicheckbox`
- `Middag\Moodle\Settings\Type\Multiselect`
- `Middag\Moodle\Settings\Type\Password`
- `Middag\Moodle\Settings\Type\Portlist`
- `Middag\Moodle\Settings\Type\Select`
- `Middag\Moodle\Settings\Type\Storedfile`
- `Middag\Moodle\Settings\Type\Text`
- `Middag\Moodle\Settings\Type\Textarea`
- `Middag\Moodle\Settings\Type\Time`

### Shared

- `Middag\Moodle\Shared\Enum\TextFormat`
- `Middag\Moodle\Shared\Util\Debug`
- `Middag\Moodle\Shared\ValueObject\LockAttempt`

### Support

- `Middag\Moodle\Support\AuthSupport`
- `Middag\Moodle\Support\CacheSupport`
- `Middag\Moodle\Support\CalendarSupport`
- `Middag\Moodle\Support\CapabilitySupport`
- `Middag\Moodle\Support\CategorySupport`
- `Middag\Moodle\Support\CheckSupport`
- `Middag\Moodle\Support\CohortSupport`
- `Middag\Moodle\Support\CompetencySupport`
- `Middag\Moodle\Support\CompletionSupport`
- `Middag\Moodle\Support\ConfigSupport`
- `Middag\Moodle\Support\ContextSupport`
- `Middag\Moodle\Support\CourseSupport`
- `Middag\Moodle\Support\CronSupport`
- `Middag\Moodle\Support\CustomFieldSupport`
- `Middag\Moodle\Support\DbSupport`
- `Middag\Moodle\Support\DiBridgeSupport`
- `Middag\Moodle\Support\EnrolSupport`
- `Middag\Moodle\Support\EventSupport`
- `Middag\Moodle\Support\FileSupport`
- `Middag\Moodle\Support\GradeSupport`
- `Middag\Moodle\Support\GroupSupport`
- `Middag\Moodle\Support\HtmlWriterSupport`
- `Middag\Moodle\Support\LangSupport`
- `Middag\Moodle\Support\LockSupport`
- `Middag\Moodle\Support\MessageSupport`
- `Middag\Moodle\Support\Moodle`
- `Middag\Moodle\Support\NotificationSupport`
- `Middag\Moodle\Support\OutputSupport`
- `Middag\Moodle\Support\PageSupport`
- `Middag\Moodle\Support\PluginSupport`
- `Middag\Moodle\Support\PreferenceSupport`
- `Middag\Moodle\Support\RequestSupport`
- `Middag\Moodle\Support\RoleSupport`
- `Middag\Moodle\Support\RouterBridgeSupport`
- `Middag\Moodle\Support\SessionSupport`
- `Middag\Moodle\Support\SettingsSupport`
- `Middag\Moodle\Support\TaskSupport`
- `Middag\Moodle\Support\ThemeSupport`
- `Middag\Moodle\Support\TimeSupport`
- `Middag\Moodle\Support\UrlSupport`
- `Middag\Moodle\Support\UserFieldSupport`
- `Middag\Moodle\Support\UserSupport`
- `Middag\Moodle\Support\VersionSupport`

### Translation

- `Middag\Moodle\Translation\MoodleTranslator`

`MoodleTranslator` is a `final readonly` Symfony Contracts translator and the
framework's `TranslationProbeInterface`, bound by `MoodleBootstrap::configure()`.
The Symfony domain is the Moodle component (a null domain, `messages` and
`validators` mean the plugin's own). A known id is resolved by Moodle: with a
locale through the string manager, without one through `get_string()`. An id the
host catalogue does not hold is formatted by Symfony's `TranslatorTrait`
(pipe plurals by `%count%`, literal placeholders), so a Validator message
template never reaches Moodle. `%name%` and `{{ name }}` become `$a->name`.
`TranslatorBagInterface` is not implemented.

### WebService

- `Middag\Moodle\WebService\AbstractExternal`

## Ports

The adapter does not define the host-bridge contracts: it implements the ports
declared in `middag-io/framework`. Depend on the framework contract, not on the
Moodle concrete. The class of each port, and so its promise, is the framework's
([port matrix](https://github.com/middag-io/middag-php-framework/blob/main/API-STABILITY.md#ports)):

- **A**, common ports, and **B**, host ports with two implementations: the
  contract is `@api` with the full promise, and the Moodle concrete keeps its
  own tag (`@api` when a consumer names it at boot, `@internal` otherwise).
- **B1**, host ports with one implementation, and **E**, ports asymmetric
  between hosts: the contract is `@api` with the full promise since framework
  2.0.0-rc.14, and so is the Moodle type that implements it. The points the
  framework leaves host-defined are stated by the Moodle type's docblock.
- **C**, services the standalone provides: the adapter implements the ones the
  host has an answer for, with the same promise.
- **D**, concepts the hosts share with no framework port: the interface is
  `@api` of this adapter, labelled host-specific, with no portability promise.
  They are `Http\Contract\RouterInterface` (its `register()` and
  `generateUrl()` match the framework's router signature kit),
  `Http\Contract\MoodleControllerInterface`, the `Domain\*\Contract`
  interfaces, the `Privacy\Contract` interfaces,
  `Output\Contract\ViewAdapterInterface` and
  `Definition\Contract\DefinitionInterface`.

| Framework port | Class | Moodle implementation | Stability here |
|---|---|---|---|
| `BootstrapInterface` | A | `Middag\Moodle\Runtime\MoodleBootstrap` | `@api`, `final` |
| `ConfigResolverInterface` | A | `Middag\Moodle\Config\MoodleConfigResolver` | `@internal` |
| `ConnectionAdapterInterface` | A | `Middag\Moodle\Database\MoodleConnectionAdapter` | `@internal` |
| `SqlDialectInterface` | A | `Middag\Moodle\Database\MoodleSqlDialect` | `@internal` |
| `VersionTrackerInterface` | A | `Middag\Moodle\Persistence\VersionTracker` | `@api`, `final` |
| `FilesystemInterface` | A | `Middag\Moodle\Filesystem\MoodledataFilesystem` | `@api`, `final` |
| `AuthenticatorInterface` | A | `Middag\Moodle\Http\Security\MoodleAuthenticator` | `@api`, `final` |
| `CapabilityCheckerInterface` | A | `Middag\Moodle\Security\MoodleCapabilityChecker` | `@api`, `final` |
| `CsrfTokenVerifierInterface` | A | `Middag\Moodle\Http\Security\MoodleSesskeyVerifier` | `@internal`, `final` |
| `ResponseEmitterInterface` | A | `Middag\Moodle\Http\MoodleResponseEmitter` | `@api`, `final` |
| `HookfileLoaderInterface` | A | `Middag\Moodle\Runtime\Loader\MoodleHookfileLoader` | `@api`, `final` |
| `HostComponentContextInterface` | A | `Middag\Moodle\Runtime\MoodleHostContext` | `@api`, `final` |
| `MaintenanceGateInterface` | A | `Middag\Moodle\Runtime\MoodleMaintenanceGate` | `@internal` |
| `UserContextResolverInterface` | A | `Middag\Moodle\Bus\MoodleUserContext` | `@api`, `final` |
| Symfony `TranslatorInterface` and `TranslationProbeInterface` | A | `Middag\Moodle\Translation\MoodleTranslator` | `@api`, `final` |
| Symfony cache `AdapterInterface` | A | `Middag\Moodle\Cache\MoodleMucAdapter` | `@api`, `final` |
| Symfony mailer `TransportInterface` (through `AbstractHostTransport`) | A | `Middag\Moodle\Mail\MoodleMailTransport` | `@internal`, `final` |
| Symfony `HttpClientInterface` (the framework's `GuardedHttpClient`, with a `DestinationGuardInterface`) | A | `Middag\Moodle\Http\Client\MoodleDestinationGuard` | `@internal`, `final` |
| `SchemaBuilderAdapterInterface` | B | `Middag\Moodle\Database\Schema\XmldbSchemaAdapter` | `@api`, `final` |
| `HostLoginPolicyInterface` | B | `Middag\Moodle\Http\Security\MoodleLoginPolicy` | `@internal`, `final` |
| `HostSessionStorage` | B | `Middag\Moodle\Http\Session\MoodleSessionStorage` | `@api`, `final` |
| `HostEventBridgeInterface` | B | `Middag\Moodle\Bus\MoodleHostEventBridge` | `@api`, `final` |
| `ConditionCompilerInterface` | B | `Middag\Moodle\Persistence\Query\SqlGenerator` | `@api`, `final` |
| `TransactionManagerInterface` | B1 | `Middag\Moodle\Database\TransactionManager` | `@api`, `final` |
| `ComponentNameResolverInterface` | B1 | `Middag\Moodle\Runtime\MoodleComponentNameResolver` | `@api`, `final` |
| `FacadeLoaderInterface` | B1 | `Middag\Moodle\Runtime\Loader\FacadeLoader` | `@api`, `final` |
| `HostKernelInterface` | E | `Middag\Moodle\Runtime\Kernel` | `@api`, abstract |
| `ActorResolverInterface` | C | `Middag\Moodle\Logging\MoodleActorResolver` | `@api`, `final` |
| `OriginResolverInterface` | C | `Middag\Moodle\Logging\MoodleOriginResolver` | `@api`, `final` |
| `InputTimeZoneProviderInterface` | C | `Middag\Moodle\Http\MoodleInputTimeZoneProvider` (bound by `configure()` unless the plugin binds its own, MDL-028 item 47) | `@internal`, `final` |
| Symfony Messenger `TransportInterface` | C | `Middag\Moodle\Bus\MoodleAdhocTransport`, `Middag\Moodle\Bus\MoodleFailureTransport` | `@api`, `final` |

Each A and B row runs the framework's conformance kit in this repository's
suite (`tests/Conformance`, `tests/Bus`, `tests/Runtime` and the integration
suite on a real site).

`MoodleSqlDialect::table()` and the record helpers of
`MoodleConnectionAdapter` take the logical table name and reach the plugin's
physical table: the component prefix Moodle requires of a plugin table (the
module name for an activity module) is prepended, so `helpdesk_tickets` of
`local_middaghelpdesk` is `{local_middaghelpdesk_helpdesk_tickets}`. A name
that is not a bare logical name, one that already starts with the plugin's
table prefix, and a physical name longer than Moodle's 53 characters throw
`InvalidArgumentException`. The query builder, the record helpers and
`table()` never name a core table (`user` is `{local_example_user}`);
hand-written SQL that writes `{user}` still runs through `execute()` and the
fetch methods (MDL-028, item 46).

`MoodleConnectionAdapter::execute()` returns the affected rows, as the
framework's `ConnectionInterface::execute()` requires, with these host limits
(MDL-028, items 40 to 43):

- Only a statement whose first keyword is `INSERT`, `UPDATE`, `DELETE` or
  `WITH` is counted; anything else, DDL, `MERGE` and `REPLACE` included,
  returns 0.
- Every failure throws `MiddagPersistenceException` with Moodle's exception
  (`dml_exception`, `ddl_exception` or `coding_exception`) as `previous`.
- On the mysql family (`mysqli`, `mariadb`, `auroramysql`) the count is
  changed rows, not matched rows. Moodle's mysqli connection never sets
  `MYSQLI_CLIENT_FOUND_ROWS`, and neither a dboption nor `extrainfo` turns it
  on. An `UPDATE` that writes the values a row already holds counts 0 there and
  1 on postgres and sqlsrv; it would count 1 on mysql too if Moodle ever set the
  flag when it connects.
- On mysql and sqlsrv, the connection's `dboptions` `logall` refuses a counted
  statement, and `logslow` refuses one the statement takes long enough to reach.
  Inside your own transaction the `logslow` refusal comes after the write ran:
  roll back when you catch it. The query log
  would write between the statement and its count.
- On postgres, a counted statement may not start with `WITH` or carry its own
  `RETURNING`, and a table with a `DO INSTEAD` or `DO ALSO` rule is not
  supported. With a read replica, list the tables it writes in
  `readonly['exclude_tables']`: Moodle does not mark them as written, so a read
  after the commit could go to a replica that has not caught up.
- On oracle (Moodle 4.5) a counted statement throws "unsupported database
  family".

On mssql (sqlsrv) the dialect writes T-SQL and the adapter finishes it before
it runs (MDL-028, item 44):

- Pagination is `OFFSET ... ROWS FETCH NEXT ... ROWS ONLY`. A query with no
  top-level ORDER BY gets `ORDER BY (SELECT NULL)` (`ORDER BY 1` after
  `DISTINCT` or on a `UNION`, `EXCEPT` or `INTERSECT`), so its order is
  unspecified: order the query when the page must be stable. A paginated
  subquery, derived table or UNION member must carry its own ORDER BY;
  without one it is refused with `MiddagPersistenceException`.
- A row lock is the table hint `WITH (UPDLOCK, ROWLOCK)` (or `HOLDLOCK` to
  share) on every table of the top-level FROM and its JOINs, so a join locks
  every table, as `FOR UPDATE` does elsewhere. The supported shape for a
  locked read on mssql is a single SELECT whose top-level sources are all
  `{table}`s (with or without aliases). A locked read with a derived table or
  a CTE as a top-level source, a table written without braces, a quoted or bracketed alias, a source
  with its own table hint, `APPLY`, `UNION`/`EXCEPT`/`INTERSECT`, or no FROM
  is refused with `MiddagPersistenceException`. Subqueries and CTEs outside
  the top-level FROM (in a WHERE, for example) are not locked, as with
  `FOR UPDATE` on postgres and mysql.
- An upsert runs as a `MERGE ... WITH (HOLDLOCK)`, and its count is the rows
  inserted or updated. A failing MERGE is an exception and leaves the session's
  NOCOUNT as it was. With `DO NOTHING`, the first of several rows with the same
  key is kept and the rest are skipped, as on postgres; rows with a NULL key
  are all kept. Any
  `INSERT ... ON CONFLICT` of the dialect's shape runs as a MERGE on mssql,
  including one written by hand.

The domain service contracts are declared here, in `Domain\*\Contract`, and
their concretes are composition roots: nothing in the adapter builds them, so a
consumer registers them by name. Each concrete is `@api` and `final`; type-hint
the interface and name the concrete only to wire it.

| Contract (`@api` here) | Moodle implementation | Stability here |
|---|---|---|
| `Domain\User\Contract\UserServiceInterface` | `Domain\User\UserService` | `@api`, `final` |
| `Domain\Enrolment\Contract\EnrolmentServiceInterface` | `Domain\Enrolment\EnrolmentService` | `@api`, `final` |
| `Domain\Message\Contract\MessageServiceInterface` | `Domain\Message\MessageService` | `@api`, `final` |
| `Domain\Group\Contract\GroupServiceInterface` | `Domain\Group\GroupService` | `@api`, `final` |
| `Domain\File\Contract\FileServiceInterface` | `Domain\File\FileService` | `@api`, `final` |
| `Domain\Platform\Contract\PlatformServiceInterface` | `Domain\Platform\PlatformService` | `@api`, `final` |
| `Domain\Task\Contract\AdhocServiceInterface` | `Domain\Task\AdhocService` | `@api`, `final` |
| `Domain\Task\Contract\ScheduledServiceInterface` | `Domain\Task\ScheduledService` | `@api`, `final` |

`Domain\Message\MessageService` takes the message provider name as its
`providerName` constructor argument (default `system_message`, the `NAME`
constant). A component whose `db/messages.php` declares a differently named
provider registers the concrete with that argument instead of extending it.
The name must be non-empty and match `/^[a-z0-9_]+$/`; any other value makes
the constructor throw `InvalidArgumentException`.

The boot-time seams a consumer instantiates and registers (for example
`MoodleHostContext`) are `@api`, by the
same rule that makes the rows above public. Type-hint the framework contract;
name the concrete only to wire it.

## Depending on `middag-io/moodle` safely

- Depend only on `@api` types. If you need behaviour exposed only by an
  `@internal` symbol, open an issue to have it promoted rather than reaching in.
- **Support starts at `2.0.0`:** require `middag-io/moodle` with `^2.0`, or with the MINOR
  whose features you use.
- The dependency direction only points downward: the adapter depends on the OSS
  framework's and ui's published `@api` and never imports the proprietary layer.
