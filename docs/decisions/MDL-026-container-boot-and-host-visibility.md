---
title: 'Container boot and host visibility: the consumer owns the composition root, each plugin boots its own kernel, services are private by default'
status: accepted
date: 2026-12-04
last-updated: 2026-12-15
lang: en
domains: [moodle, container, runtime, security]
deciders: [leadership]
decision: 'The library ships no composition root: the consuming plugin owns a root class that builds its container and a plugin class, final class Kernel extends Middag\Moodle\Runtime\Kernel, whose static entry points (handle(), get(), decideForAction(), request(), dispatch()) reach that plugin''s own kernel instance (own container, facade slot, Model slot and component context), which the base kernel keeps per static::class; the library also ships MoodleBootstrap (a BootstrapInterface implementation), MoodleContainerCache (the only code that names the dump path, the key and the debug flag), HostCallback (what a callback does when its plugin''s boot fails) and the Moodle channel of the framework''s library version guard; a static entry on the base class throws, so a callback reaches only its own plugin''s kernel; every service is private except facade accessors and ids tagged middag.host_entry; the compiled container is dumped under Moodle''s local cache directory, keyed by the plugin version on disk, the environment and the debug flag; the only require_login() call of a route is the one inside MoodleAuthenticator::check().'
related: ['middag-php-framework:FW-001', 'middag-php-framework:FW-008', 'middag-php-framework:FW-012', 'middag-php-framework:FW-014', 'middag-php-framework:FW-015', 'middag-php-framework:FW-016', 'middag-php-framework:FW-019', 'middag-php-framework:FW-020', 'middag-php-framework:FW-022', 'middag-php-framework:FW-023', 'middag-php-framework:FW-024', MDL-006, MDL-009, MDL-022, MDL-023, MDL-024, MDL-025, MDL-027, MDL-028]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-026: Container boot and host visibility: the consumer owns the composition root, each plugin boots its own kernel, services are private by default

## Context

A Moodle request runs plugin code from many entry points that no kernel owns: a page script, a `lib.php` callback, a scheduled or adhoc task, an event observer, a privacy provider, an upgrade step. Each of them needs its plugin's compiled container, and none of them can receive an injected service. The container has to answer six questions before any rule about routes makes sense.

- **Who composes it.** The framework fixes that hosts are adapters and that the consumer owns the composition root (FW-015). A library that ships its own root decides for every plugin what is bound.
- **How many kernels a process has.** One per plugin (FW-016). Two framework-based plugins from different vendors can be installed on one site, and Moodle fires callbacks of every installed plugin in any request, so the request that serves plugin A also runs plugin B's `lib.php` callbacks, tasks and privacy code. Each callback has to reach its own plugin's kernel, whichever plugin's page it runs on.
- **What the outside may read.** A compiled Symfony container removes services that nothing injects, so a lookup by id from a callback sees a missing service unless the service is public. Making everything public hides wiring mistakes and lets any code reach any service.
- **Where the compiled container lives.** Its dump is PHP code that every request includes. Moodle plugin directories are web-served, and a cluster node has a local cache directory that other nodes do not share.
- **Who decides who is logged in.** Moodle's `require_login()` redirects, throws and calls other plugins' callbacks. The framework has one gate (FW-020), and a second login check beside it can disagree with it.
- **What two plugins share in one process.** They share the PHP process, the unprefixed `Middag\*` classes and Moodle's own state (the session, the sesskey, `$USER`, `core\di`). They must not share a container, a facade slot, a Model connection or a component identity, and a mix of library versions has to be reported.

The framework ADRs fix the container contract (FW-012, FW-022), the gate and the ports (FW-020, FW-024), the static-state rule (FW-016) and the infrastructure services (FW-023). This record fixes how the Moodle library and the consuming plugin use them, and it is the one record that names the composition root, the build order, the per-plugin kernel and the callbacks outside the kernel.

## Decision

### Composition root

The library ships no composition root. The consuming plugin owns two classes. Their names are the consumer's; their shape is the contract. The plugin's `Kernel` is `final class Kernel extends Middag\Moodle\Runtime\Kernel` and names the plugin; `MoodleComposition` builds its container. Every entry calls a static method of the plugin's `Kernel`, and the base kernel keeps one instance per `static::class`, so the first call boots it and every later call reaches the same instance (FW-016, kernel slot):

```php
// classes/Kernel.php
namespace local_example;

// A ZIP install ships its own vendor/; a Composer install at the Moodle root has
// none, and Moodle has already registered the root autoloader.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php'; // registers the autoloader; boots nothing
}

/** The plugin's kernel. Every entry point calls a static method of this class. */
final class Kernel extends \Middag\Moodle\Runtime\Kernel
{
    protected static function componentName(): string { return 'local_example'; } // MoodleHostContext::fromComponent()
    protected static function facadeBase(): string { return PluginFacade::class; }  // declares its own facadeSlot()
    protected static function modelBase(): string { return PluginModel::class; }    // uses OwnsModelSlot
    protected static function builder(): Closure { return MoodleComposition::build(...); }
}

// classes/MoodleComposition.php (same namespace, the same require_once at file scope)
final class MoodleComposition
{
    /** The di_configuration callback of db/hooks.php. It registers; it never boots a kernel. */
    public static function exportToMoodleDi(\core\hook\di_configuration $hook): void
    {
        DiBridgeSupport::registerExport('local_example', ReportService::class, static fn (): object => Kernel::get(ReportService::class));
        DiBridgeSupport::configure($hook, 'local_example');
    }

    /** Called by the base kernel on the first boot. Returns the compiled builder, or the dumped container on a warm boot. */
    public static function build(RouterInterface $router): ContainerInterface
    {
        $component = Kernel::component();
        $cache = new MoodleContainerCache($component, Environment::getEnvironment(), MoodleContainerCache::debug());

        if (($container = $cache->load()) !== null) {
            return self::bindSynthetics($container, $router);
        }

        $builder = new ContainerBuilder();
        $builder->setResourceTracking(MoodleContainerCache::debug());

        // 1. Synthetic definition for what the host hands in.
        $builder->register(RouterInterface::class)->setSynthetic(true);

        // 2. The Moodle bindings, then the framework defaults, which fill what nobody bound.
        $builder->setDefinition(MoodleCapabilityMap::class, self::capabilityMap());
        // ExampleFacade: the plugin's facade base, whose facadeSlot() returns itself.
        $bootstrap = new MoodleBootstrap($component, failureTable: 'local_example_failed', facadeBase: ExampleFacade::class);
        $bootstrap->configure($builder);
        // configure() defines InertiaConfiguration through MoodleInertiaBootstrap::configuration() and the
        // framework registers InertiaRequestListener; a plugin that needs another configuration redefines
        // that id here, and adds shared props as services tagged SharedPropsProviderInterface::TAG (FW-016).

        // Cache area binding: the adapter needs this plugin's component and MUC area, so the root defines it.
        $builder->register('cache.app', MoodleMucAdapter::class)
            ->setArguments(['local_example', 'app']);
        FrameworkDefaults::register($builder);

        // 3. HTTP kernel and messenger.
        HttpKernelFactory::register($builder);
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, self::messengerOptions());

        // 4. Discovery over the plugin's module directories (their classes/ directory), then the facade classes.
        $facades = [];
        foreach (self::MODULE_DIRECTORIES as [$root, $namespace]) {
            $facades = [...$facades, ...ServiceDiscovery::register($builder, $root, $namespace, sourceDirectory: 'classes')];
        }
        $facades = [...$facades, ...array_values((new FacadeLoader())->getDefinitions())];

        // 5. Modules: each extension, then its build() (FW-012, FW-022).
        self::registerModules($builder);

        // 6. Ids that code outside the container reads by id.
        foreach ([AccessGate::class, AccessRequirementReader::class, ReportService::class, FileDownload::class, SyncOrders::class] as $id) {
            $builder->findDefinition($id)->addTag('middag.host_entry');
        }

        // 7. The framework passes and the event dispatcher, last before the compile;
        //    FacadeSwapPass refuses a facade off the plugin's slot (middag.facade_base).
        KernelPasses::register($builder, $facades);

        // 8. Compile, then dump under Moodle's local cache directory.
        $builder->compile();
        $cache->dump($builder);

        return self::bindSynthetics($builder, $router);
    }
}
```

The plugin declares its slots once, in three small classes of its own beside its `Kernel` (FW-016, FW-022):

```php
abstract class PluginFacade extends AbstractFacade
{
    protected static function facadeSlot(): string { return self::class; }
}

final class PluginHookFacade extends HookFacade
{
    protected static function facadeSlot(): string { return PluginFacade::class; }
}

abstract class PluginModel extends Model { use OwnsModelSlot; }
```

The entry code is a few lines each. No entry point builds a container, reads `$CFG` for wiring or calls `require_login()` for a route, and no `db/*.php` file calls the kernel:

```php
// index.php
require_once(__DIR__ . '/../../config.php');
\local_example\Kernel::handle();

// lib.php
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php'; // registers the autoloader; boots nothing
}

// user callback of the interface kind: gated (see the callback table)
function local_example_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    return HostCallback::forInterfaceCallback(
        static function () use ($context, $filearea, $args) {
            if (\local_example\Kernel::decideForAction(FileDownload::class, 'serve') !== AccessOutcome::Granted) {
                return false;
            }

            return \local_example\Kernel::get(FileDownload::class)->serve($context, $filearea, $args);
        },
        neutral: false,
    );
}

// classes/task/sync_orders_task.php, system callback: not gated
public function execute(): void {
    // A boot that fails throws: Moodle marks the task failed and reschedules it
    \local_example\Kernel::get(SyncOrders::class)->run();
}
```

`Middag\Moodle\Runtime\Kernel` is `@api` and `abstract`: it implements the framework's `HostKernelInterface` (FW-024), which the framework marks `@api`. Its public methods are static, read the instance of `static::class` through `static::`, never `self::`, and are the whole host API:

```php
public static function init(): void;                     // boots this plugin's kernel; nothing once it is booted
public static function container(): ContainerInterface;
public static function component(): HostComponentContextInterface;
public static function get(string $id): object;
public static function decideForAction(string $class, string $method): AccessOutcome;
public static function request(?string $baseUrl = null): Request;
public static function dispatch(object $event, ?string $eventName = null): object;
public static function swap(string $id, object $instance): void;
public static function resetAll(): void;                 // throws LogicException outside PHPUnit and Behat

abstract protected static function componentName(): string;
abstract protected static function facadeBase(): string;
abstract protected static function modelBase(): string;
abstract protected static function builder(): Closure;   // Closure(RouterInterface): ContainerInterface
protected static function modulePlugins(): array;        // the plugin's module plugins, read without a boot (MDL-023); default []
```

`handle()`, `handleReturning()` and `handleRequest()` (MDL-023) and `errorLogger()` are static methods of the same class.

- `init()`, `container()`, `get()`, `decideForAction()`, `dispatch()`, `handle()`, `handleReturning()` and `handleRequest()` boot the kernel of `static::class` on the first call and reach that instance afterwards. `component()`, `request()`, `errorLogger()`, `swap()` and `resetAll()` never boot: `component()` answers `MoodleHostContext::fromComponent(static::componentName())`, built once per plugin class and kept with the instance slots, so `build()`, the version guard and the status check read it without a kernel; `request()` reads only `$CFG` and the globals; `swap()` throws `LogicException` before the kernel is booted. Two plugins are two classes, so they have two instances. Called on `Middag\Moodle\Runtime\Kernel` itself, a static method has no instance and throws `LogicException` that says to call the plugin's own `Kernel` class. `resetAll()` throws `LogicException` unless `PHPUNIT_TEST` or `BEHAT_SITE_RUNNING` is defined and true.
- `get()` reads a public service of this plugin's container. It throws `ServiceNotFoundException` for a private id ("Visibility"). `container()` answers the same container, with the same visibility.
- `request()` is the one place that builds the `Request` for a callback outside the kernel: host and port come from `$CFG->wwwroot`, not from the `Host` header (MDL-023).
- `decideForAction()` reads the requirements of the named action with `AccessRequirementReader::forAction()` (FW-020) and calls `AccessGate::decide()` of this plugin's container. When the kernel is handling a request it uses the main request of its `RequestStack`. Outside the kernel it builds one `Request` with `request()` and keeps it in the kernel together with the `$USER->id` it was built for, and builds a new one when `$USER->id` differs, so that `check()` runs once per user. It pushes that request onto the `RequestStack` before the decision and pops it in a `finally` block (MDL-024). A refused `pluginfile` callback answers `false`, which is Moodle's own refusal for that callback.
- A callback reaches its kernel through its own plugin's `Kernel` class. Nothing in the process remembers "the current plugin", so nothing has to know the caller, and a callback of plugin B never reads plugin A's gate, capability map or accepted token services.

**Rules of the root:**

- The library contains no class that names a plugin or owns the build order. Only the base kernel creates an instance, of `static::class`, and the plugin's `Kernel` is the only class that names the builder.
- The file of the plugin's `Kernel` and of `MoodleComposition` requires the plugin's Composer autoloader at file scope when the plugin ships one (`require_once __DIR__ . '/../vendor/autoload.php';` behind an `is_file()` test), and so does every file Moodle includes that names a library class before them (`lib.php`, `db/tasks.php`). Registering an autoloader is not a boot (FW-016). A plugin is installed in one of two modes, and the library supports both:
  - **ZIP**, with its own `vendor/` inside the plugin directory. The plugin's files register it.
  - **Composer at the Moodle root** (Moodle 5.2 and newer, MDL-87473), with no `vendor/` in the plugin. Moodle registers the root autoloader (`$CFG->root/vendor/autoload.php`) before any plugin file runs, and Composer resolves one version of each package for every plugin installed that way.

  The vendor directory the version guard checks is `Runtime\PluginVendorDirectory::of(Kernel::component()->basePath())`: the plugin's own `vendor/` when it holds a Composer set, otherwise the first `vendor/` above the plugin directory that holds `middag-io/moodle` (the root vendor directory). The walk ends at the first `vendor/` that holds a Composer set (`vendor/composer/`), the vendor directory of the project Moodle runs in, so a `vendor/` of another project further up is never used; a project with another Composer `vendor-dir` gets the `unverifiable` result. Per-plugin isolation does not depend on `vendor/`: the kernel, the container and the slots are kept per `Kernel` class in both modes.
- The first boot of a plugin, in this order: reports the environment hint; checks that the facade base declares its own slot (`AbstractFacade::slotOf()`, FW-022) and that the Model base itself uses `OwnsModelSlot`, and throws `LogicException` that names the plugin and the class otherwise; builds the container through the builder (on a warm boot `build()` returns the dumped container and compiles nothing); binds the plugin's facade base to the container (`$facadeBase::setFacadeContainer()`) and sets the connection, the cast resolver and the Model event dispatcher on the plugin's Model base; runs each module's `register()` and `boot()`; and runs the framework's library version guard ("Two plugins in one process").
- A failure anywhere in these steps throws `Middag\Moodle\Exception\KernelBootException` (`@api`, extends `RuntimeException`, carries the cause). No half-built kernel is kept: the kernel unbinds the facade slot and calls `resetSlot()` on the Model base it bound, and keeps the exception for the process. A later call of that plugin in the same process rethrows the same exception without building again (FW-016). `KernelBootException::isRepeat()` is false on the first throw and true afterwards, so `HostCallback` and the task base write their `critical` line once per process.
- A call that reaches a plugin whose kernel is still booting (a callback, an observer or a DI export factory reached from a module's `boot()`) throws `LogicException` that names the plugin's `Kernel` class; it never builds a second kernel and never returns the half-built one. The base kernel marks the class as booting before the build and clears the mark in a `finally` block.
- The composition root gives `MoodleBootstrap` the plugin's facade base (`facadeBase:`, the class that extends `AbstractFacade` and whose `facadeSlot()` returns itself). `configure()` sets it as the framework's `middag.facade_base` parameter, and the framework's `FacadeSwapPass`, which `KernelPasses::register()` adds, refuses at the compile every facade class it is given whose slot is the default one (`AbstractFacade::class`, the `HookFacade` without a subclass included) or another plugin's, naming the facade base, the class and its slot, before anything is bound (FW-016, FW-022). An occupied slot at boot is a different case: it is replaced with a warning. Every plugin has a facade base (`Kernel::facadeBase()` is abstract), so the composition root always passes it: the first boot fails with `LogicException`, which `KernelBootException` carries, when the container holds no `middag.facade_base` equal to `static::facadeBase()`, so a composition that left it out never runs without the slot check.
- `exportToMoodleDi()` registers the DI exports without booting the kernel (MDL-006). Each factory it registers calls `Kernel::get()` of its own plugin when Moodle resolves the id.
- The build order inside `build()` is fixed: the synthetic router; the `MoodleBootstrap` configuration (the plugin's own `InertiaConfiguration` or shared-props providers, when it has them) and then the cache area binding; `FrameworkDefaults::register()`, which fills what nobody bound; `HttpKernelFactory::register()`; `MessengerDefinitions::register()` and `MessengerConfigurator::configure()`; `ServiceDiscovery` over the plugin's module directories; the `FacadeLoader` definitions; the module loader (extensions, then `build()`); the `middag.host_entry` tags; `KernelPasses::register()` with the facade classes, last; compile; dump. A root that calls `FrameworkDefaults::register()` before the bootstrap gets the same services: the bootstrap takes the place of what the framework binds by itself, and never of what the plugin bound. The framework's default is told by comparison with the defaults of an empty builder; so a plugin that wants one of them, such as UTC for the input time zone, registers its class under the interface id, or binds it after `configure()`.
- The one synthetic id is `RouterInterface::class`. There is no synthetic kernel, because the kernel's API is static and no service reads it by id, and there are no `moodle.*` synthetic services. `MoodleBootstrap` aliases `Symfony\Component\Routing\Generator\UrlGeneratorInterface` to it, so the framework's `redirectToRoute()` and Inertia redirects generate through the router of the plugin. It is set after the compile, on the compiled builder and on the dumped container alike (FW-012).
- `build(RouterInterface $router): ContainerInterface` returns the compiled `ContainerBuilder` on a cold boot and, on a warm boot, the object that `MoodleContainerCache::load()` instantiates from the dump. Both are a `ContainerInterface`, and a test proves they resolve the same services.
- **Cache area binding.** `cache.app` needs the plugin's Moodle component and MUC area, which the library cannot know, so the consumer root defines `cache.app` as `MoodleMucAdapter(component, area)` itself, after the `MoodleBootstrap` configuration (MDL-028). The area is declared in the plugin's own `db/caches.php`.
- The plugin's `index.php`, `lib.php` callbacks, task classes and privacy provider call only static methods of the plugin's `Kernel`: an entry method, or `get()` of an id tagged `middag.host_entry`, or `decideForAction()`. Nothing else crosses from Moodle code into the container, and no `db/*.php` file calls the kernel.
- `AccessGate` and `AccessRequirementReader` carry `middag.host_entry`, so a callback outside the kernel reads the same gate as the kernel listener. The `MoodleBootstrap` tagging pass tags `CommandSerializer::class` `middag.host_entry`, so the messenger task bases read it by that class id and not by an alias (MDL-027); `RecurringCommandCatalog` and `messenger.bus.default` are host entries of the framework definitions. Every id a callback or an export reads by id, such as `FileDownload` and `SyncOrders` in the example, carries the tag in step 6; `decideForAction()` reads `AccessGate` and `AccessRequirementReader` through those tags.

### What this record needs from the framework

The framework contracts this record relies on, each fixed in a framework ADR and each a requirement on the framework build that this library depends on:

1. **Discovery over `classes/`.** `ServiceDiscovery::register()` takes a `string $sourceDirectory = 'src'` argument (FW-022). With `sourceDirectory: 'classes'` it discovers `{$projectRoot}/classes` and throws no `LogicException` for a missing `src/`. A plugin directory has `classes/` and no `src/`.
2. **One environment hint.** `Environment::reportHostHint(?string $hint): void` (FW-022) stores the adapter's raw hint in a slot that the closed list of FW-016 names, and `Environment::getEnvironment()` reads that slot after `PHPUNIT_TEST`, `MIDDAG_ENV` and `APP_ENV`. `ServiceDiscovery`, `#[When]` and the dump key all read `Environment::getEnvironment()`.
3. **Per-plugin slots.** `AbstractFacade::facadeSlot()` and `HookFacade` in a plugin slot (FW-022); a slot that is already bound is replaced and a warning is logged; `OwnsModelSlot` for the plugin's Model base (FW-016).
4. **The library version guard.** `LibraryVersionGuard`, `LibraryVersionMismatch` (kinds `mismatch` and `unverifiable`) and `LibraryVersionNoticeInterface` with `notify(LibraryVersionMismatch $mismatch): bool` and its `NullLibraryVersionNotice` default (FW-016). The guard memoises per process and vendor directory while the registered vendor directories stay the same.
5. **Per-plugin session bag keys** for the framework's session bridge, `_middag_<component>_attributes` and `_middag_<component>_flashes`, with the host sesskey and Moodle's notification queue left site-wide (FW-021; MDL-025).
6. **The kernel slot and the single Inertia writer.** The static entry points of `KernelInterface` on a plugin class with the instance kept per `static::class` (FW-016, FW-007, FW-024); `InertiaRequestListener` (FW-016, FW-001); `HttpKernelInterface::SUB_REQUEST` for a plugin that is not the serving one (FW-001).

### Two plugins in one process

Moodle calls the callbacks of every installed plugin. A request that plugin A serves can run a callback, a hook, an observer, a task or a privacy callback of plugin B, another framework-based plugin. Each plugin boots its own kernel (FW-016), so B's features, navigation, fragments, hooks, tasks and privacy, work on A's pages as they do on B's own. A "plugin" is the unit with one composition root: one kernel, one slot, and one `vendor/` for a ZIP install (plugins installed through Composer at the Moodle root share the root `vendor/`). An extension of a plugin joins it as a module and is not a plugin.

1. **What a plugin owns.** Its `Kernel` class, instance and container (and its own dump file); its facade slot (its own abstract facade base overriding `facadeSlot()`, and its own `HookFacade` subclass in that slot); its Model slot (`PluginModel` with `OwnsModelSlot`, which the kernel configures); its component context (injected through the container; no code of the library reads or writes the process-wide `HostContext`); its `MoodleCapabilityMap` and its authenticator with the accepted token services; its routes and controllers; its session bag keys (MDL-025).
2. **There is no global kernel.** Every static method of the base kernel reads the instance of `static::class`, and a callback calls its own plugin's `Kernel` class. No method of the library returns "the" container. The adapter's own static state is the closed list of boot slots below, each with the reset seam `Kernel::resetAll()` unless named, kept closed by `Architecture/MoodleStaticSurfaceListTest` as FW-016 asks of a host adapter:
   - the kernel instances and the component contexts, keyed by plugin class (`Kernel::$instances`, `Kernel::$components`);
   - the booting marks and the remembered boot failures, keyed by plugin class (`Kernel::$booting`, `Kernel::$failedBoots`);
   - the serving plugin of the request, decided from the received request, written once (`Kernel::$servingPlugin`, MDL-023);
   - the registration mark of the fatal-error and shutdown guard (`Kernel::$shutdownGuardRegistered`, MDL-023);
   - the DI export registry of `DiBridgeSupport`, keyed by component and then by service id, and the ids already added to `core\di` with the component that added each (reset by `DiBridgeSupport::reset()`, MDL-006).
3. **What the plugins share, on purpose.** Moodle's session and the one sesskey: both plugins validate against the same Moodle sesskey (MDL-022), and Moodle's notification queue stays site-wide. `$USER`, `core\di` and Moodle's capability system: each plugin maps its domain capabilities to its own Moodle capabilities through its own `MoodleCapabilityMap`. The environment hint, which comes from Moodle's signals and never from a plugin, so both plugins write the same value. The Inertia configuration and shared props, which are process-wide and cannot be split by slot: each plugin's container holds the framework's `InertiaRequestListener`, which the framework registers, with that plugin's `InertiaConfiguration` (defined by `MoodleBootstrap::configure()` through `MoodleInertiaBootstrap::configuration()`, redefinable by id in the plugin's root) and its shared-props providers (services tagged `SharedPropsProviderInterface::TAG`), on `kernel.request` at priority 384, above `ValidateRequestListener` (256) and every listener that can answer, for the main request only. It calls `reset()` on `InertiaAdapter`, `InertiaFactory` and `InertiaVersionManager` and `InertiaManager::flush()`, binds the kernel's `request_stack`, and then writes every setting and every shared prop of the plugin (FW-016, FW-006, FW-001). Every handling that is not the serving plugin's host entry is a `SUB_REQUEST` (MDL-023), so its listener writes nothing. The listener keeps the request it wrote for in a field of its own kernel, compared by identity. The page is built on `kernel.view` (priority 8) by `InertiaRequestListener::onView` of the plugin's own kernel from the event's request; a request it did not record (a sub-request, a guest plugin inside a served request, a duplicated request) throws a `LogicException` that names the route, before the shared props are read. Neither `InertiaFactory::currentRequest()` nor a request attribute decides it (FW-016). No plugin calls an Inertia method at boot, in a callback or in a task.
4. **What a callback does when its plugin's boot fails.** A boot failure is a real defect of that plugin: the callback's first static call on its `Kernel` throws `KernelBootException`. Within one process the base kernel remembers the failure, so later calls of that plugin rethrow it without booting again, and the `critical` line is written once per process (FW-016). The callback kind decides who catches it, because Moodle catches different things:

   | Kind | What the callback does | Why |
   |---|---|---|
   | Interface callbacks: navigation extension, output hook, fragment, `pluginfile` | `HostCallback::forInterfaceCallback()` catches `KernelBootException`, writes one `critical` line through `ErrorLogLogger` (MDL-028), which needs no container, and returns the neutral value (`null`, empty, or `false` for `pluginfile`). | Moodle does not catch an exception from these callbacks, so a throw would break the page of every plugin on the site. |
   | Scheduled and adhoc tasks | Throws the boot exception. Cron marks the task failed and reschedules it; an adhoc row is bound by Moodle's 12 attempts (MDL-027). | Cron catches `\Throwable` per task. |
   | Privacy provider | Throws the boot exception. | The privacy manager catches per component and reports it failed; an empty answer would claim there is no data (MDL-009). |
   | Event observer | `HostCallback::forObserver()` catches `KernelBootException`, writes one `critical` line and returns. | Moodle catches only `\Exception` around an observer and does not deliver the event again; the line is the trace. |
   | Install, upgrade and uninstall steps | Throws the boot exception. | Moodle's upgrade stops and reports the plugin; a silent step would record an upgrade that did not run. |
   | External service functions | Throws the boot exception. | `external_api::call_external_function()` catches `\Throwable` per call and answers an error for that call only, so a batched ajax request answers the other plugin's calls. |
   | DI export factory | Throws the boot exception. | The plugin that asked Moodle's container for the service gets the failure; a null service would fail later with no cause. |
   | Any callback not listed | Throws the boot exception. | A neutral value is safe only where this table names it. |

   Only a boot failure is handled this way. Any other failure of a callback propagates for every kind.
5. **`db/*.php` files and the DI hook never boot a kernel.** Moodle includes `db/*.php` during install and upgrade, on admin pages and, for `db/tasks.php`, for every component in one request; it fires `di_configuration` inside `config.php`, before any entry. The DI export is registered in the hook callback without a kernel and resolved lazily (MDL-006). The `di_configuration` callback registers the plugin's autoloader in every request of the site, which fixes the load order of FW-011 for plugins that export a service. The scheduled-task rows come from the `#[RecurringCommand]` attributes, read without a container (MDL-027).
6. **Library versions across plugins.** In 2.0.0 every framework-based plugin on a site uses the same versions of the middag-io libraries and the same minor of every `symfony/*` package the guard compares. Classes are not prefixed, a class name loads once per process, and the autoloader registered last answers first (FW-011). The kernel runs the framework's `LibraryVersionGuard::check()` over the vendor directory that serves the plugin (`PluginVendorDirectory::of()`, see "Rules of the root") at the end of the first boot, with `Middag\Moodle\Runtime\MoodleLibraryVersionNotice` (`final`, `@internal`, bound by `MoodleBootstrap::configure()`) as the implementation of `LibraryVersionNoticeInterface`; the checking pass fails the compile when that interface points to `NullLibraryVersionNotice` (FW-016). What the guard compares (FW-016):
   - it reads `<dir>/composer/installed.php` of each registered Composer loader and compares only the sets that hold a `middag-io/*` package; Moodle's own `vendor/` (registered on Moodle 5.1 and newer) is not compared in 2.0.0 while it holds no `middag-io/*` package, which is the case when no plugin is installed through Composer at the Moodle root; with such a plugin it is the root vendor directory and is compared (Deliberate exceptions);
   - every `middag-io/*` package by normalized version, or by reference for a `dev-*` version (a normalized version ending in `-dev` counts as `dev-*`); every `symfony/*` package of the set by minor (`X.Y`), since `installed.php` carries no dependency graph; a different `symfony/*` patch gives no result;
   - it skips `symfony/polyfill-*`, `symfony/*-contracts`, entries marked `dev_requirement` and entries without `version`;
   - any difference of a `middag-io/*` package, by normalized version or by reference for a dev version, is an `error`;
   - the result is `unverifiable` alone when nothing comparable was read; an unreadable set whose directory holds `middag-io/` (`is_dir('<dir>/middag-io')`) adds an `unverifiable` result beside the real mismatches, and an unreadable set of a third party is skipped and never hides a difference between two plugins.

   The guard logs through the container's PSR-3 logger, never through `MoodleLogger` (MDL-028), without an absolute path: a numbered difference, a `symfony/*` minor difference, two `dev-*` references that differ and a `dev-*` version against a numbered one at `error`, and an `unverifiable` result at `warning`. The notice class:
   - stores the results of its plugin in one entry of a Moodle application cache, `\cache::make_from_params(cache_store::MODE_APPLICATION, <component>, 'libraryversions')`: the map from fingerprint (plugin, package and both versions; plugin and reason for `unverifiable`) to result, with the name of the other plugin and no directory, read and written under a `\core\lock` lock, with no expiry, since `notify()` can run in any request;
   - returns true from `notify()` only when the fingerprint was not stored yet, so a standing mismatch is logged once per site and again only when its fingerprint changes or after a cache purge;
   - when it cannot store (cache off, a failing store), returns true once per process and false afterwards, and logs the store failure at `warning` once; it never throws.

   Administrators see the result through the Check API, one status check per plugin. `Middag\Moodle\Runtime\MoodleLibraryVersionCheck` (`final`, `@api`) extends `\core\check\check`; the plugin returns `new MoodleLibraryVersionCheck(Kernel::class)` from its `<component>_status_checks()` callback, and Moodle shows it in the status report to users with `report/status:view`. It reads `$kernelClass::component()`, which boots nothing. `get_name()` answers a fixed English text followed by the component name, so the plugin ships no language string and two plugins show two distinct rows. `get_result()` boots no kernel: it builds a guard without the container (`ErrorLogLogger`, MDL-028, and the same notice class) and calls `check()` for its own plugin when the report renders, after Moodle included the `lib.php` of every plugin that declares the callback, so a mix is shown whichever plugin booted first. It shows the union of the stored results of its plugin and of that check. A stored result is removed when the check, made while the other plugin's vendor directory is registered, no longer returns it; when the plugin it names is no longer installed (`core_component`); and an `unverifiable` one when the check ran. The boot-time call stores and never removes. An uninstall also purges every cache (`uninstall_plugin()` ends in `purge_all_caches()`). The result is `result::OK` with nothing to show, `result::WARNING` for an `unverifiable` result and `result::ERROR` for a mismatch (FW-016: one copy is the lower one, so the fixes of the higher version may not be active). It names both plugins, the package and both versions through `s()`, says that the fixes of the higher version may not be active, shows no file path, and names a copy outside the site's plugin directories "a copy outside the site's plugins". Nothing writes to `\core\notification`, because that queue is site-wide and shown to the user of the request. The plugin keeps running on the loaded classes; the mismatch is reported and never repaired.
7. **What the library promises.** Two framework-based plugins on one site work in the same request: each runs its own kernel, and none reads another's container, slot or gate. The condition is one set of `middag-io/*` versions and one minor of every `symfony/*` package the guard compares, which the guard checks. Namespace-prefix isolation and a shared runtime plugin are outside 2.0.0.

`HostCallback` is `final` and `@api`:

```php
public static function forInterfaceCallback(Closure $callback, mixed $neutral = null): mixed;
public static function forObserver(Closure $callback): void;
```

`HostCallback` catches only `KernelBootException`, writes its `critical` line through `ErrorLogLogger` when `isRepeat()` is false, and returns the neutral value or returns.

### Who calls `require_login()`

- No plugin code calls `require_login()` for a route.
- `MoodleAuthenticator::check()` runs Moodle's own login check at system context with the redirect prevented: `require_login(null, false, null, false, true)`. It answers `false` for `require_login_exception` and for a `moodle_exception` whose error code is one of `forcepasswordchangenotice`, `nopasswordchangeforced`, `usernotfullysetup`, `sitepolicynotagreed` and `loginasonecourse`. Any other throwable (a `dml_exception`, a `coding_exception`) is not caught and the framework's error listener answers 500. It also answers `false` for the guest user. The web-service token step has its own closed list of refusals (MDL-024).
- With the redirect prevented, `tool_mfa` does not refuse a pending second factor: its manager answers `NO_REDIRECT` and `require_login()` returns. Moodle enforces the second factor in its `after_config` hook, and `check()` adds its own refusal on a session entry so a framework route never depends on that hook. A request that a token authenticated has no session and no second factor, as in Moodle, so the refusal applies to the session entry only (MDL-024).
- A denial goes through the gate's redirect to `loginPath()`, which is the step Moodle waits for (FW-020, MDL-024). The web-service token step is inside the same authenticator (MDL-024).
- The course and enrolment check of `require_login($course, $cm)` runs in `MoodleControllerInterface::preHandle()`, which the adapter's listener calls at priority 40 on `kernel.controller` after the gate (FW-014, FW-020). It is the only other `require_login()` call, and it runs for controllers that implement `MoodleControllerInterface`.
- A controller constructor and a route class call neither.

### Host callbacks outside the kernel

Moodle calls plugin code that no route reaches. The table is closed: a callback is either a system callback or a user callback, and a callback not listed as system is a user callback.

| Callback | Kind | What it does |
|---|---|---|
| Navigation extension, `pluginfile`, output fragments, external service functions, and any callback that returns domain data or changes state | user | Calls `decideForAction()` on its own kernel, which calls `AccessGate::decide()` with the requirements that `AccessRequirementReader` reads from a named domain action (the class and method that carry `#[Auth]`). A result other than `Granted` stops the callback before it reads, returns or changes anything, and the callback answers with Moodle's own refusal for its type. |
| Scheduled tasks, adhoc tasks, install, upgrade, uninstall, event observers, the privacy provider | system | Reads no request input and is not gated. Moodle's cron, upgrade or event dispatch started it, and there is no caller to authenticate. A messenger adhoc task never rethrows, except in two cases: the send to the retry or failure transport fails, or the boot fails. Then the exception propagates, the original message is not acknowledged, the task rethrows so Moodle redelivers it, and the task base logs it at `critical` (MDL-027). |

A system callback that starts to read a request value (`$_GET`, `required_param()`, a header) is a user callback and is gated.

### The container seam

- `ContainerFactory` is an instance class, `@internal`, that each `Kernel` owns: `new ContainerFactory(Closure $builder)` takes a `Closure(RouterInterface): Symfony\Component\DependencyInjection\ContainerInterface` (not the PSR-11 interface: the seam needs `set()` for the synthetic service). `getInstance(RouterInterface $router): ContainerInterface` returns the container the builder produced, built once for that kernel. Both are typed on that interface, so a compiled builder and a dumped container both fit. The class has no static member, so two kernels hold two containers.
- After the compile the kernel binds its facade base to the container and then runs each module's `register()` and `boot()` (FW-012), under the framework's `BootIsolateFailurePolicy`: a module of the plugin that fails stops it, and one of another plugin of the site is left out, with the ones that need it, and named in a `critical` line. Whose a module is comes from the first namespace of its class, which is how Moodle finds it: another installed component is a third party, and anything else, the libraries included, is of the plugin. A plugin that registers a `BootFailurePolicyInterface` decides otherwise (amendment of 2026-12-28).
- `ContainerFactory::reset()` discards the cached container of that kernel, clears the facade slot it bound (`clearResolvedInstances()`, then `setFacadeContainer(null)`) and keeps the builder. It exists for tests. `Kernel::resetAll()` empties every boot slot of the base kernel, also for tests.
- The boot slots of the adapter are the closed list of rule 2 of "Two plugins in one process". `PrivacyProvider` keeps no static registry (MDL-009).

### `MoodleBootstrap`

`MoodleBootstrap` is `@api`, `final`, and implements the framework's `BootstrapInterface` (FW-024, class A):

```php
public function __construct(string $component, ?string $failureTable = null, string $flashBag = FlashBag::class, ?string $facadeBase = null); // $failureTable: null without a failure table (MDL-027 item 32); $facadeBase: null only for a container no Kernel boots
public function configure(ContainerBuilder $builder): void; // sets middag.facade_base when a facade base is given
public function platform(): string;      // 'moodle'
public function getProjectRoot(): string; // the component's basePath(): the plugin directory, or '' when the context has none
public function getOptions(): array;      // ['failureTable' => ?string]
```

- `MoodleBootstrap` answers `platform()` with `moodle`. The component context answers `getProjectRoot()`: it is the plugin directory that `HostComponentContextInterface::basePath()` returns. `getOptions()` carries the failure table name and no value read from `$CFG`. The root builds it with `new MoodleBootstrap($component, failureTable: ...)` and calls `configure($builder)` once; there is no static entry point.
- `configure()` binds, by interface id, one Moodle adapter for each port the host answers: authentication (`AuthenticatorInterface` to `MoodleAuthenticator`); capability (`CapabilityCheckerInterface` to `MoodleCapabilityChecker`, which takes a `MoodleCapabilityMap`); config (`ConfigResolverInterface`); connection and dialect (`ConnectionAdapterInterface`, `SqlDialectInterface`); translator (the Symfony `TranslatorInterface` with `TranslationProbeInterface`) and `ViolationKeyMap`; logger (the PSR-3 `LoggerInterface`); view (`ViewAdapterInterface`); user context (`UserContextResolverInterface`); the library version notice (`LibraryVersionNoticeInterface` to `MoodleLibraryVersionNotice`); and the port adapters that MDL-023 to MDL-028 define: response emitter, host session storage, CSRF verifier, mail transport, destination guard (`@internal`), maintenance gate, filesystem, version tracker, transaction manager and event bridge. It also registers the two Messenger transport factories of MDL-027, defines the three `messenger:failed:*` commands with Symfony's own classes tagged `middag.host_entry` (MDL-027, item 30), and sets the container parameter `kernel.debug` to `MoodleContainerCache::debug()` (MDL-023).
- `configure()` adds two `@internal` compiler passes in `PassConfig::TYPE_BEFORE_OPTIMIZATION`. The first, the tagging pass at priority 50, inside the range FW-022 reserves for passes that tag services (11 to 99), tags `CommandSerializer::class` `middag.host_entry` when the definition exists and runs the failure table check of MDL-027. It runs after Symfony's autoconfiguration at 100, so it sees the `messenger.message` tags. The second, the checking pass at priority 5, runs after the framework's `RecurringCommandPass` at 10, so a module pass that tags `middag.recurring_command` or `scheduler.task` between 11 and 49 has run, and before `AddScheduleMessengerPass` at 0. It reads the resource tag `middag.recurring_command` with `findTaggedResourceIds()`, runs the rules of MDL-027 items 21 and 22 and fails the compile for a `scheduler.task` tag. Both fail the compile with `MoodleConfigurationException` on a violation. What the checking pass finds is told at the end of the compile, together with the errors that the framework collects (FW-025); the failure table check stops at once, because the framework's pass over the queues would stop next, with a message that names no table. A third pass, at priority 200, keeps the names of the classes that `#[When]` or `#[WhenNot]` left out in production, and the boot that compiled writes them in one `warning` line (amendments of 2026-12-28). None of this happens when `configure()` is called, so the order of steps 2 and 3 of the build does not matter for it.
- It binds no cache adapter: `MoodleMucAdapter` needs the consumer's component and area, so the consumer root defines `cache.app` itself (cache area binding, MDL-028).
- `MoodleCapabilityMap` is `@api` and is the seam through which `MoodleCapabilityChecker` maps a domain capability to the plugin's own Moodle capability. The consumer supplies it before `configure()` runs. A build without it fails the compile with the autowiring error that names the checker and the missing map.
- Every binding is private. The Moodle logger binding keeps the `middag.host_entry` tag that the framework default carries, so the logger stays readable by id (FW-022).
- No binding reads `$CFG`, `$DB`, `$PAGE`, `$USER` or `$OUTPUT` into a definition argument. Adapters read Moodle's globals at call time, so the dump holds structure and no configuration value or credential, and a config change needs no recompile. The one value read from `$CFG` at build time is `kernel.debug`, and it is part of the dump key.
- The five synthetic `moodle.*` services (`moodle.db`, `moodle.cfg`, `moodle.page`, `moodle.output`, `moodle.user`) do not exist.

### Event dispatcher

- `KernelPasses::register()` calls the framework's `EventDispatcherRegistrar::register()` (FW-022), idempotently. The root calls `KernelPasses::register()` once, last before the compile, so the registrar runs after the plugin's definitions.
- `Kernel::dispatch()` is `EventDispatcherRegistrar::resolve(static::container())->dispatch($event, $eventName)`, called on the plugin's own `Kernel` class, so the container is the plugin's (FW-007). When the service is missing, it throws `LogicException` that names `EventDispatcherRegistrar::register()` and `KernelPasses::register()`, outside any wrapping of listener failures.

### Facades

- The library ships `FacadeLoader` and no facade class: neither a concrete facade nor a base. Each Moodle plugin declares its own abstract facade base that extends the framework's `Middag\Framework\Kernel\Facade\AbstractFacade` and overrides `facadeSlot()`, and its own `HookFacade` subclass in that slot (FW-022). Its facades extend its own base.
- The default slot is for the standalone runtime only. The kernel binds the container to the plugin's facade base after the compile (`setFacadeContainer()`), as FW-012 orders, and the first boot refuses a base on the default slot ("Rules of the root"). A slot that already holds another container is replaced and a warning is logged (FW-022).
- `FacadeLoader` implements the framework's `FacadeLoaderInterface`. It reads only the directories the consumer declares. With none declared, it reads `classes/facade` of the host plugin. The fixed scan of `extensions/*_facade.php` is not in the library: a plugin that has that layout declares the directory. The loader runs in a cold build only and keeps no cache of its own, because a warm boot loads the dump.
- The facade classes it finds go to `KernelPasses::register()`, so each accessor id becomes swappable and public through the framework's passes.
- `swap()` of the facade and `Kernel::swap()` rebind every future resolution of the accessor, as FW-022 describes: the facade root, `Kernel::get()` and an action argument. They do not reach an object that was built before the swap. `Kernel::swap()` delegates to the framework's swap registry of that plugin's container, so it refuses an id that is not a facade accessor (`LogicException`) and an instance of another type (`InvalidArgumentException`). The library keeps no override array of its own.
### Controllers

- Controllers are services that `ServiceDiscovery` registers from the plugin's module directories. Autoconfiguration adds the tag `controller.service_arguments` (FW-019), and Symfony's `RegisterControllerArgumentLocatorsPass`, added by `KernelPasses::register()`, builds the argument locator and makes the controller public, as Symfony does (FW-022). The `RouteLoader` reads routes and registers no definition. A controller outside the discovered directories is not a service, and a route that points to it fails with the framework's explicit error (FW-019).
- No resolver reads a controller or an action argument from the container by id. `AbstractController::container()` is the subscribed locator of FW-022, and the base has no `getService()`.
- A pass that a module or the plugin adds to tag services for these tags uses a priority from 11 to 99 (FW-022).

### Visibility

- Every discovered service, every framework default and every Moodle binding is private.
- The framework's `HostVisibilityPass` is the only code that makes a service public for the host. It publishes the facade accessor ids that `FacadeLoader` supplies and every definition tagged `middag.host_entry`. The Moodle library ships no visibility pass of its own.
- An id exported to Moodle's DI (`DiBridgeSupport`) is tagged `middag.host_entry`. The factory it registers resolves through its own plugin's `Kernel::get()`.
- `get()` of a service that is not public throws `Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException`, a `NotFoundExceptionInterface`. The message names the id and says that code outside the container reads only facade accessors and ids tagged `middag.host_entry`, and that the definition needs that tag. `get()` never answers `null` and never wraps the exception in a `RuntimeException`.

### Environment

The adapter reports Moodle's raw hints to the framework's `Environment`, which maps them (FW-022). The adapter does not map and does not read a plugin configuration key. `MoodleEnvironmentHint::report()` (`@internal`) calls `Environment::reportHostHint()` when a plugin's kernel is created, before the build, so `ServiceDiscovery`, `#[When]` and the dump key read the same `Environment::getEnvironment()`.

| Moodle signal | Raw hint |
|---|---|
| `PHPUNIT_TEST` constant defined and true | `test` (the framework reads the constant itself) |
| `BEHAT_SITE_RUNNING` constant defined | `test` |
| `$CFG->debugdeveloper` true | `dev` |
| none of them | no hint, so `prod` |

The `MIDDAG_ENV` and `APP_ENV` variables, which the framework reads first, override the hints. The environment decides `#[When]` and the dump key. The hint comes from Moodle's signals and never from a plugin, so two plugins write the same value.

### `MoodleContainerCache`

`Middag\Moodle\Runtime\MoodleContainerCache` is `final` and `@api`. It is the only code that names the dump path, the dump class and the debug flag; the consumer root writes none of them.

```php
public function __construct(HostComponentContextInterface $component, string $environment, bool $debug);
public function load(): ?ContainerInterface;                 // warm boot: the dumped container, or null
public function dump(ContainerBuilder $compiled): void;      // cold boot: ConfigCache and PhpDumper
public static function debug(): bool;                        // the one computation of kernel.debug
```

`debug()` is `!empty($CFG->debugdisplay) && debugging('', DEBUG_DEVELOPER)` (MDL-023). The root calls `load()` first and `dump()` after `compile()`. `MoodleHostContext::fromComponent(string $component): self` (`@api`) builds the component context from the running site: the component name, the plugin directory and the plugin version read by including the plugin's `version.php` from `core_component::get_plugin_directory()`, never the `config_plugins` value. It throws `MoodleConfigurationException` when the component has no version on disk, so `assetVersion()` is never empty.

### Compiled container and its dump

- The cold build compiles once and `dump()` writes the result with `PhpDumper` through `ConfigCache`, which writes to a temporary file and renames it, so a concurrent request never reads a half-written file. `load()` includes the dumped class and instantiates it, and does not compile (FW-012).
- **Location.** The dump lives under Moodle's local cache directory, `make_localcache_directory('middag/<component>/container')`, which is `$CFG->localcachedir`. It never lives inside the plugin directory, which Moodle serves, and never inside `$CFG->cachedir`, which cluster nodes share. When the directory cannot be created or written, the boot throws `MoodleConfigurationException` that names the path. It does not fall back to another directory. The dump is never read from a path that a request can name.
- **Trust and permissions.** The dump is PHP that every request includes, trusted like Moodle's own compiled files under `localcachedir`. The directory and the file take `$CFG->directorypermissions` and `$CFG->filepermissions`, and the site's data root must not be writable by other local users.
- **Key.** The file name and the dumped class name carry exactly four values: the component, the plugin version on disk (`MoodleHostContext::fromComponent()`), the environment (`dev`, `test` or `prod`) and the debug flag, which is the `kernel.debug` value (MDL-023). During an install or an upgrade the `config_plugins` version is absent or older than the code, and the dump follows the code. A change in any one of the four values selects another file, so a `dev` and a `prod` container, or the containers of two versions, never share a file, and two plugins load two differently named classes in one process. Files of other versions are never read.
- **Purge.** `purge_caches()` with its default options, which includes the `other` option, removes `$CFG->localcachedir` through `purge_other_caches()`, so the dump is gone and the next request compiles again. A selective purge that leaves out `other` (for example `['theme' => true]`) keeps it. Moodle's MUC is not involved.
- **Cluster.** Each node has its own `$CFG->localcachedir`. A node compiles and dumps its own container and never reads another node's file. Moodle marks a purge with `$CFG->localcachedirpurged`, and `make_localcache_directory()` makes a node that missed the purge remove its local directory on the next call, so every node ends up purged.
- **Freshness.** With the debug flag on, the cache tracks the resources of the build, so an edited source file refreshes the dump. With it off, the dump is trusted until a purge or a version change. A deployment that changes code without a version change purges the caches on every node (`purge_caches()` or `admin/cli/purge_caches.php`); until then the old dump, including the access declarations it compiled, stays in force. The release notes of a security fix say so.


## Symfony reference

Versions: 7.4 is `symfony/dependency-injection`, `symfony/http-kernel` and `symfony/filesystem` v7.4.25 with `symfony/config` v7.4.24; 8.1 is `symfony/dependency-injection`, `symfony/http-kernel` and `symfony/filesystem` v8.1.13 with `symfony/config` v8.1.12. A path with one number is the same line on both.

| Concern | Package and file | 7.4 | 8.1 |
|---|---|---|---|
| A compiled container removes a private service that nothing injects; `get()` then throws and tells the caller to make it public | `symfony/dependency-injection Container.php` (`get()`, the removed-or-inlined message) | `:201`, `:243` | `:202`, `:244` |
| The not-found exception implements the PSR not-found interface | `Exception/ServiceNotFoundException.php` | `:21` | `:21` |
| Unused definitions are removed after the optimization passes | `Compiler/RemoveUnusedDefinitionsPass.php` | `:23`, `:32` | `:23`, `:32` |
| Controllers tagged `controller.service_arguments` are made public and get an argument locator | `symfony/http-kernel DependencyInjection/RegisterControllerArgumentLocatorsPass.php` | `:54`, `:56` | `:54`, `:56` |
| Action arguments from that locator | `symfony/http-kernel Controller/ArgumentResolver/ServiceValueResolver.php` | `:26` | `:26` |
| Pass types and priorities: `TYPE_BEFORE_OPTIMIZATION`, `TYPE_BEFORE_REMOVING`, `addPass()` | `symfony/dependency-injection Compiler/PassConfig.php` | `:26`, `:28`, `:130` | `:26`, `:28`, `:131` |
| Resource tracking switch | `ContainerBuilder.php` (`setResourceTracking()`) | `:184` | `:186` |
| Compile | `ContainerBuilder.php` (`compile()`) | `:810` | `:808` |
| Dump a compiled container | `Dumper/PhpDumper.php` (`dump()`) | `:131` | `:133` |
| `ConfigCache` is always fresh without debug when the file exists; with debug it checks resources | `symfony/config ConfigCache.php` (`isFresh()`) | `:59` | `:59` |
| The dump is written through a filesystem `dumpFile()`, then `chmod` to `0666` minus the umask | `symfony/config ResourceCheckerConfigCache.php` (`write()`) | `:108-115` | `:108-115` |
| `dumpFile()` writes a temporary file, then renames it | `symfony/filesystem Filesystem.php` | `:673`, `:702` | `:678`, `:707` |
| The kernel includes the dump when it exists, checks freshness only with debug, and uses the object the file returns | 7.4 `symfony/http-kernel Kernel.php`; 8.1 DI `Kernel/KernelTrait.php` (`initializeContainer()`, the `include`) | `:420`, `:435` | `:120`, `:133` |
| The container class name carries the environment and the debug flag | same files (`getContainerClass()`) | `:391` | `:269` |
| The dump call | same files (`dumpContainer()`) | `:709` | `:359` |
| `#[When]` takes `dev`, `test` or `prod` | `symfony/dependency-injection Attribute/When.php` | `:20` | `:20` |

| Moodle host fact | File | 4.5 | 5.3 |
|---|---|---|---|
| `require_login()` and its `$preventredirect` argument | `lib/moodlelib.php` | `:2254` | `:2259` |
| Guest and timed-out session handling | same file | `:2306` | `:2316` |
| Forced password change throws `moodle_exception` when the redirect is prevented | same file | `:2373`, `:2387`, `:2389` | `:2384`, `:2398`, `:2400` |
| Site policy throws `moodle_exception` when the redirect is prevented | same file | `:2458`, `:2461` | `:2469`, `:2472` |
| `require_login()` runs every plugin's after-login callback | same file | `:2440-2444` | `:2451-2455` |
| With the redirect prevented the second factor answers `NO_REDIRECT` and does not refuse | `admin/tool/mfa/classes/manager.php` | `:450-452` | `:492-494` |
| The second factor is enforced by the `after_config` hook | `admin/tool/mfa/db/hooks.php`; `admin/tool/mfa/classes/hook_callbacks.php` | `:34-35`; `:48-53` | `:34-35`; `:48-53` |
| `require_login_exception` extends `moodle_exception` | `lib/classes/exception/require_login_exception.php` | `:29` | `:29` |
| `$CFG->localcachedir` is not shared by cluster nodes; default under `dataroot` | `lib/setup.php` | `:42`, `:231-232` | `:42`, `:232-233` |
| `make_localcache_directory()`, the `.lastpurged` file against `localcachedirpurged` | `lib/setuplib.php` | `:1581`, `:1595`, `:1601`, `:1619` | `:1572`, `:1586`, `:1592`, `:1610` |
| `purge_caches()`; the `other` option; `purge_other_caches()` removes `localcachedir` and sets `localcachedirpurged` | `lib/moodlelib.php` | `:1213`, `:1245`, `:1256`, `:1280-1281` | `:1222`, `:1254`, `:1265`, `:1289-1290` |
| `$CFG->debugdeveloper` | `lib/setup.php` | `:751` | `:755` |
| `BEHAT_SITE_RUNNING` defined; `PHPUNIT_TEST` read | `lib/setup.php` | `:135`, `:51` | `:136`, `:51` |
| `WS_SERVER` defaults to false; the web-service entry defines it before `config.php` | `lib/setup.php`; `webservice/rest/server.php` | `:349-351`; `:31` | `:350-352`; `:31` |
| `$CFG->dirroot` is the served tree and holds the plugin directories | `lib/setup.php` | `:62` | `:62` |
| The DI hook and `add_definition()`; the DI container | `lib/classes/hook/di_configuration.php`; `lib/classes/di.php` | `:31`, `:76`; `:28`, `:37` | `:31`, `:76`; `:28`, `:37` |
| The plugin directory lookup; the plugin's `version.php` is read from it | `lib/classes/component.php` (`get_plugin_directory()`) | `:1133` | `:1517` |
| An upgrade runs `db/upgrade.php` before the stored version changes | `lib/upgradelib.php` | `:750-767` | `:776-793` |
| Directory and file permissions and the umask | `lib/setup.php` | `:65-76` | `:66-77` |
| What Moodle catches around a callback: cron catches `\Throwable` per scheduled and per adhoc task; the privacy manager catches `\Throwable` per component; the event manager catches `\Exception` around an observer | `lib/classes/cron.php`; `privacy/classes/manager.php`; `lib/classes/event/manager.php` | `:420`, `:529`; `:609-614`; `:154-162` | `:422`, `:536`; `:609-614`; `:154-162` |
| What Moodle does not catch: a hook callback and a plugin function called through `component_callback()` | `lib/classes/hook/manager.php`; `lib/moodlelib.php` | `:323`; `:7494` | `:323`; `:7440` |
| Moodle builds `core\di` and fires `di_configuration` inside `config.php` | `lib/setup.php`; `lib/classes/di.php` | `:1213`; `:144` | `:1212`; `:193` |
| Plugin status checks come from `<component>_status_checks()` | `lib/classes/check/manager.php` | `:104` | `:105` |
| A check's default name is the language string `check<id>` of its component; the result statuses | `lib/classes/check/check.php` (`get_name()`); `lib/classes/check/result.php` | `:110-112`; `:46`, `:70`, `:77` | `:110-112`; `:47`, `:71`, `:78` |
| An application cache made from parameters, with no `db/caches.php` definition | `cache/classes/cache.php` (`make_from_params()`) | `:207` | `:207` |
| Uninstalling a plugin purges every cache | `lib/adminlib.php` (`uninstall_plugin()`) | `:132`, `:254` | `:118`, `:240` |
| The status report needs `report/status:view` | `report/status/settings.php` | `:27-28` | `:27-28` |
| The ajax service runs a batch of external functions; each call is caught per `\Throwable` | `lib/ajax/service.php`; `lib/external/classes/external_api.php` | `:83`; `:264` | `:85`; `:269` |
| An upgrade reads the `db/tasks.php` of each updated plugin | `lib/upgradelib.php` (`upgrade_component_updated()`) | `:619` | `:619` |

## Deliberate exceptions

- **The plugin's `Kernel` is not a Symfony `Kernel`, and the root is a consumer class.** Symfony's application owns its kernel and its cache directory. Here the host owns the process and many entry points, so the plugin's `Kernel` only names the plugin and its builder, the consumer's composition root plays the part of `Kernel::build()`, and the library ships only the abstract base kernel and the seam (FW-012, FW-015).
- **`build()` and the seam are typed on `ContainerInterface`, not on `ContainerBuilder`.** A warm boot loads the dumped container class, which is not a `ContainerBuilder`, so the seam is typed on Symfony's `ContainerInterface`. The cold path returns the compiled builder, which is also a `ContainerInterface`.
- **`MoodleContainerCache` writes the dump, not the framework's `ContainerFactory`.** FW-012 and FW-022 have the framework factory dump the container for a host with a writable cache directory. Here the consumer root owns the builder (FW-015) and the dump location, the key and the debug flag must come from one place, so the Moodle library's `MoodleContainerCache` is that place and the consumer root calls it.
- **`MoodleContainerCache::load()` instantiates the dumped class.** Symfony's kernel includes a file that returns the container object. The dump of this record defines the class (`PhpDumper` with the `class` option) and `load()` does `require_once` and `new`, because the class name is the dump key and the cache already computes it.
- **Host code reaches a kernel through static methods of the plugin's `Kernel` class, not through a global.** Moodle callbacks cannot receive services (FW-016), so each calls `get()` on its plugin's `Kernel`. The base kernel keeps the instance per `static::class`, as FW-016 fixes for every host adapter, and a static method on the base class throws, so a static call never resolves another plugin's kernel. The kernel reads only what is public, and the visibility rule keeps the set small and named. The slots that hold the kernels are closed boot slots of the adapter with a reset seam (FW-016).
- **The dump lives in `$CFG->localcachedir`, not in a `var/cache` of the project.** Moodle owns its cache directories and their purge. The price is one cold compile per node after each purge.
- **The dump key uses the version on disk.** The `config_plugins` version changes after the plugin's upgrade step ran, and the dump must follow the code during an install or an upgrade.
- **`require_login()` runs inside the authenticator.** Moodle's own login check runs the site policy and the forced password change through code that no other port reaches. The framework gate stays the only decision point, and the authenticator is its login strategy (FW-020). The authenticator adds its own second-factor refusal on a session entry, because `require_login()` with the redirect prevented does not refuse one.
- **The course check stays in `preHandle()`.** It needs `$course` and `$cm`, which no generic port expresses. It runs after the gate and before the action (FW-014).
- **System callbacks are not gated.** Moodle's cron, upgrade and event dispatch have no caller to authenticate. The table closes the set, and a callback that reads request input is a user callback.
- **A boot failure does not fail every kind of callback the same way.** An interface callback and an observer log at `critical` and answer the neutral value, and a task, a privacy callback, an upgrade step and an external function throw, because Moodle catches an exception in the second group and not in the first (rule 4 of "Two plugins in one process").
- **A library version mix is reported, not prevented.** Prefixing the `Middag\*` libraries per plugin (PHP-Scoper, Strauss) would break the public API names that consumers type-hint and extend, and a shared runtime plugin would make every plugin depend on a plugin it does not ship. Neither is part of 2.0.0. The guard cannot repair a mix: refusing to boot would take down a plugin on a site where another vendor's plugin loaded first, so the plugin keeps running on the loaded classes and the Check API shows the mismatch.
- **A `symfony/*` difference of patch level gives no notice.** The guard compares `symfony/*` by minor (FW-016): a patch release keeps the API, and a notice for every patch would teach administrators to ignore the check.
- **Moodle's own `vendor/` is not compared while it holds no `middag-io/*` package** (no plugin installed through Composer at the Moodle root; for that case see the root-install exception below). On Moodle 5.1 and newer the host registers its own Composer loader, which then holds `symfony/*` packages and no `middag-io/*` package. The guard compares only sets with a `middag-io/*` package, so a plugin alone on such a site raises no error that the administrator cannot fix. The plugin's loader still sits in front of Moodle's, so a `symfony/*` class Moodle has not loaded yet can come from the plugin; the supported Moodle and Symfony lines are fixed in the adapter's support matrix, outside the guard in 2.0.0.
- **A Composer install at the Moodle root is compared through the root vendor directory.** Plugins installed that way have no `vendor/` of their own, and Composer already resolves one version of each package for all of them, so they raise no notice among themselves. The root set holds the `middag-io/*` packages and is compared like a plugin's set, so a ZIP plugin with other versions on the same site still raises the check. Looking for the plugin's own `vendor/` alone would report the check as unverifiable on every root install, a WARNING the administrator cannot clear.
- **`symfony/polyfill-*`, `symfony/*-contracts` and `dev_requirement` entries are not compared.** They do not follow the Symfony minor line, or never reach production.
- **A numbered version with a different reference is not compared.** A fork or an edited vendor copy with the same version number is not detected; the guard compares the release a plugin declares, not its bytes (FW-016).
- **The status check compares only the plugins loaded in that request.** Moodle includes the `lib.php` of the plugins that declare the callback, not every plugin, so a plugin whose `lib.php` is not included there is compared only by the boot-time checks and the stored results (FW-016).
- **A failed boot is not tried again in the same process.** A page with several callbacks of a broken plugin would otherwise compile once per callback, at the cost of another plugin's page. The next request tries again.
- **The notice goes through the Check API, not `\core\notification`.** The notification queue is site-wide and shown to the user of the request, whoever that is; a status check is shown only to users who may see the status report.
- **The Inertia configuration and the debug tracer are process-wide.** FW-016 lists them as not scopable by slot. Only the main-request listener of the serving plugin writes the Inertia configuration.
- **A swap does not reach an object built before it, or a consumer wired by another id of the same service.** This is the limit FW-022 states, and it holds here unchanged.
- **The Moodle environment hints do not include a plugin configuration key.** The environment comes from the framework's variables and from Moodle's own debug and test signals.
- **Stale dump files stay until a purge.** A file of another version is never read, and removing it is Moodle's purge, not the library's job.

## Tests that prove it

| Clause | Test (under `tests/` of middag-io/moodle) | State |
|---|---|---|
| The library ships no composition root and no plugin `Kernel`; only the base kernel creates an instance, of `static::class` | `Architecture/NoCompositionRootInLibraryTest` | coded |
| The root's shape: every static entry of the plugin's `Kernel` reaches the same instance, the first call boots it and binds the facade and Model slots before the modules boot | `Runtime/Composition/MoodleCompositionShapeTest` (`everyEntryReachesTheSameInstance`, `theFirstCallBoots`, `theSlotsAreBoundBeforeModuleBoot`) | coded |
| `component()`, `request()`, `errorLogger()`, `swap()` and `resetAll()` never boot, and `build()` reads the component during the boot; `resetAll()` outside a test throws | `Runtime/KernelSlotPerPluginTest` (`componentNeverBoots`, `buildReadsTheComponentDuringBoot`, `resetAllOutsideATestThrows`) | coded |
| The base kernel keeps one instance per plugin class, so the static entry points of two plugin kernels never meet, and a static entry on the base class throws (FW-016) | `Runtime/KernelSlotPerPluginTest` (`twoPluginKernelsKeepTheirOwnInstance`, `aStaticEntryNeverReadsAnotherPluginsKernel`, `aStaticEntryOnTheBaseClassThrows`) | coded |
| The adapter's static state is the closed list of boot slots, each reset by its seam | `Architecture/MoodleStaticSurfaceListTest`, `Runtime/KernelSlotPerPluginTest` (`resetAllEmptiesEverySlot`) | coded |
| A facade class on the default slot, `HookFacade` without a subclass included, is refused at the first boot before anything is bound; a Model base that does not use `OwnsModelSlot` itself is refused; an occupied slot is replaced with a warning (FW-016) | `Runtime/KernelSlotsTest` (`aPluginOnTheDefaultFacadeSlotIsRefusedAtBoot`, `aHookFacadeWithoutSubclassIsNotHandedToAPluginComposition`, `aModelBaseOnTheDefaultSlotIsRefused`, `anOccupiedSlotIsReplacedWithAWarning`) | coded |
| `MoodleBootstrap` sets `middag.facade_base` from the plugin's facade base, and the compile refuses a facade on the default slot, on another plugin's slot, or the `HookFacade` without a subclass, and lets the plugin's slot pass | `Runtime/FacadeBaseParameterTest` (`theBootstrapSetsTheFacadeBaseParameter`, `aFacadeOnThePluginsSlotCompiles`, `aFacadeOnAnotherSlotIsRefusedAtTheCompile`) | coded |
| The first boot fails when the container holds no `middag.facade_base`, so a composition without `facadeBase:` never runs unchecked | `Runtime/KernelFacadeBaseBootTest` | coded |
| A failed boot keeps no half-built kernel, unbinds its slots and is not tried again in the same process; a call during the boot of the same plugin throws | `Runtime/KernelSlotPerPluginTest` (`aFailedBuildKeepsNoHalfBuiltKernel`, `aFailedBootUnbindsItsSlots`, `aFailedBootIsTriedOncePerProcess`, `aReentrantCallDuringBootThrows`) | coded |
| The DI export is registered in the hook callback without a kernel, and its factory builds the kernel at first resolution (MDL-006) | `Support/DiBridgeHookTimingTest` | coded |
| No `db/*.php` file calls the kernel and each loads with no composition; an included entry file registers the autoloader and builds no kernel | `Integration/DbFilesNeverBootTest` (`noDbFileCallsKernel`, `everyDbFileLoadsWithoutAComposition`, `anIncludedEntryFileRegistersTheAutoloaderAndBuildsNoKernel`) | coded |
| The build order is fixed and `KernelPasses::register()` runs last before the compile | `Runtime/Composition/BuildOrderTest` | coded |
| `FrameworkDefaults::register()` before or after the bootstrap gives the same services, and what the plugin bound before, between or after them stays | `Runtime/Composition/BothOrdersTest` | coded |
| A warm boot instantiates the dumped class and resolves the same services as the cold build; `build()` returns a `ContainerInterface` on both paths | `Runtime/Composition/WarmBootParityTest` (`aWarmBootInstantiatesTheDumpedClass`, `coldAndWarmResolveTheSameServices`, `buildReturnsAContainerInterfaceOnBothPaths`) | coded |
| Entry points call only static methods of the plugin's `Kernel` and read `middag.host_entry` ids; the `pluginfile` example decides with `decideForAction()` and answers `false` on a refusal | `Integration/FixturePluginEntryTest` (`entriesCallOnlyThePluginKernel`, `thePluginfileExampleFollowsTheReaderContract`) | coded |
| `decideForAction()` reads the requirements with the reader, uses the main request while the kernel handles one, and otherwise pushes one built request onto the `RequestStack`, pops it in `finally` and keeps it with the `$USER->id` it was built for, so `check()` runs once per user | `Runtime/KernelDecideForActionTest` (`itUsesTheReaderAndTheMainRequest`, `outsideTheKernelItPushesOneRequestAndPopsIt`, `theCallbackRequestIsKept`, `aUserSwitchBuildsANewCallbackRequest`, `eachKernelDecidesOnItsOwnGate`) | coded |
| `request()` is the one request construction for callbacks, with the host from `wwwroot` | `Runtime/KernelRequestHostTest` (MDL-023) | coded |
| Every id a callback or an export reads by id carries `middag.host_entry` in the root | `Runtime/Composition/HostEntryIdsTest` | coded |
| No code calls `require_login()` for a route except the authenticator and the `preHandle()` course check | `Architecture/NoRequireLoginInRoutesTest` (MDL-024) | coded |
| `check()` calls `require_login(null, false, null, false, true)`; `require_login_exception` and the five listed error codes give `false`; any other throwable is not caught; a guest gives `false`; a denial reaches the gate's redirect to `loginPath()` | `Http/Security/MoodleAuthenticatorTest` (`checkRunsRequireLoginAtSystemContextWithoutRedirect`, `aListedMoodleExceptionIsFalse`, `anUnexpectedMoodleExceptionIsNotSwallowed`, `theGuestUserIsNotAuthenticated`), `Http/EventListener/RouteAccessListenerMoodleTest` (`aDenialRedirectsToTheLoginPath`) | coded |
| A pending second factor is refused on a session entry and `require_login()` alone would pass; a token request is not refused for it | `Integration/Security/MoodleSecondFactorTest` (`aPendingSecondFactorIsNotAuthenticated`, `requireLoginAloneWouldPass`, `aTokenRequestIsNotRefusedForAPendingFactor`) (MDL-024) | coded |
| The enrolment check runs in `preHandle()` at priority 40, after the gate and before the action | `Http/EventListener/MoodlePreHandleListenerTest` (`theCourseCheckRunsAfterTheGate`) | coded |
| User callbacks call `AccessGate::decide()` with the reader's requirements and a refusal stops them before they read or change anything | `Architecture/HostCallbackTableTest` (MDL-024; `userCallbacksAreGatedAndSystemCallbacksReadNoRequest`), `Http/HostCallbackGateTest` (MDL-024; `aUserCallbackRunsOnlyOnGranted`, `aRefusedCallbackDoesNothing`) | coded |
| System callbacks read no request input and are not gated; a messenger adhoc task rethrows only when the retry or failure send fails or the boot fails | `Architecture/HostCallbackTableTest` (MDL-024), `Bus/MoodleAdhocTaskRethrowTest` (MDL-027) | coded |
| The container seam is an instance of each kernel: it accepts a builder and a dumped container, builds once, two kernels hold two containers, `reset()` discards the container and keeps the builder, and no static container exists | `Runtime/ContainerFactorySeamTest` (`theSeamAcceptsABuilderAndADumpedContainer`, `theContainerIsBuiltOncePerKernel`, `twoKernelsHoldTwoContainers`, `resetDiscardsTheContainerAndKeepsTheBuilder`, `noStaticContainerExists`) | coded |
| Two plugins in one process: each resolves only its own container, facade slot, Model slot, component context, routes and capability map; the sesskey is the shared Moodle sesskey; the second plugin's callbacks work on the first plugin's page; nothing reads across plugins | `Integration/TwoPluginsOneProcessTest` (`differentRequestsEachBootTheirOwnPlugin`, `eachPluginResolvesOnlyItsOwnContainer`, `eachPluginBindsItsOwnFacadeSlot`, `eachPluginKeepsItsOwnModelSlot`, `eachPluginUsesItsOwnComponentContext`, `eachPluginRegistersItsOwnRoutes`, `bothPluginsUseTheSharedMoodleSesskey`, `capabilitiesAreMappedPerPlugin`, `aCallbackOfTheSecondPluginWorksOnTheFirstPluginsPage`, `noPluginReadsAnotherPluginsServicesGateOrTokenServices`, `theInertiaConfigurationIsWrittenByTheServingPlugin`, `aNestedHandleOfAnotherPluginIsASubRequest`, `twoComponentsLoadTwoDumpedClasses`, `theScheduledTaskPageListsBothPlugins`, `anUpgradeOfBothPluginsCompletes`, `aBatchedAjaxCallOfTheSecondPluginAnswers`) | coded |
| The serving plugin's listener resets and writes the whole Inertia configuration at priority 384 on the main request; another plugin's listener writes nothing (FW-016) | `Runtime/InertiaListenerRegistrationTest` (`theListenerRunsAt384OnTheMainRequestOnly`, `aGuestPluginWritesNoInertiaState`) | coded |
| A boot failure: an interface callback and an observer log `critical` once per process and return the neutral value; a task, a privacy callback, an upgrade step, an external function, a DI export factory and an unlisted callback throw; a failure that is not a boot failure is not handled; a broken plugin does not break another plugin's page | `Runtime/HostCallbackTest` (`anInterfaceCallbackLogsCriticalAndReturnsNeutral`, `anObserverLogsCriticalAndReturns`, `theCriticalLineIsWrittenOncePerProcess`, `aTaskAndAPrivacyCallbackRethrow`, `anExportFactoryRethrows`, `anUnlistedCallbackRethrows`, `anotherFailureIsNotHandled`), `Integration/TwoPluginsOneProcessTest` (`aBrokenPluginDoesNotBreakAnotherPluginsPage`) | coded |
| The kernel runs the guard over the vendor directory that serves the plugin at the first boot (its own `vendor/`, or the root vendor directory of a Composer install at the Moodle root); the notice stores each result under its fingerprint in the application cache, returns true only for a new fingerprint, logs a store failure once per process and never throws; a host refuses the null notice; a standing mismatch is logged once per site; the plugin keeps running | `Runtime/KernelLibraryGuardTest` (`theGuardRunsOverThePluginsOwnVendor`, `aMissingVendorNeverStopsTheBoot`, `aNullNoticeIsRefusedOnAHost`), `Runtime/PluginVendorDirectoryTest` (`aZipPluginKeepsItsOwnVendorDirectory`, `aRootInstallUsesTheRootVendorDirectory`, `aProjectThatHoldsMoodleIsFoundAboveIt`, `aVendorDirectoryWithoutAComposerSetIsSkipped`, `aComposerSetWithoutTheLibraryEndsTheWalk`, `withNoVendorDirectoryTheAnswerIsThePluginsOwnPath`, `anUnknownPluginDirectoryKeepsThePreviousAnswer`), `Runtime/MoodleLibraryVersionCheckTest` (`aRootInstallComparesTheRootVendorDirectory`), `Runtime/MoodleLibraryVersionNoticeTest` (`theNoticeIsPersistedOnce`, `aStandingMismatchIsLoggedOncePerSite`, `theLoadOrderDoesNotRewriteTheRecord`, `theNoticeNeverThrows`, `aStoreFailureLogsOncePerProcess`, `theNoticeNeverWritesToCoreNotification`) | coded |
| The Check API runs the guard without a kernel when the report renders; a mix shows whichever plugin booted first; a solved mismatch leaves the screen; an `unverifiable` result reaches it; a mismatch is `ERROR` and `unverifiable` is `WARNING`; plugin, package and versions are escaped and no path is shown; the name carries the component and needs no language string; an uninstalled other plugin clears its notice | `Runtime/MoodleLibraryVersionCheckTest` (`theCheckRunsTheGuardWithoutAKernel`, `aPluginThatAlwaysBootsFirstStillShowsTheMix`, `aSolvedMismatchLeavesTheScreen`, `anUnverifiableResultReachesTheNotice`, `aMismatchIsAnError`, `theNoticeEscapesPluginAndVersion`, `theNoticeShowsNoAbsolutePath`, `theNameCarriesTheComponent`, `anUninstalledPluginClearsItsNotice`) | coded |
| On a Moodle site, the status report shows the check only to a user with `report/status:view`, and a mix raises the check on the other plugin's request | `Integration/LibraryVersionMixTest` (`aNonAdministratorNeverSeesTheNotice`, `aMixRaisesTheCheckOnTheOtherPluginsRequest`, `aMatchRaisesNothing`) | coded |
| The library promises the same-version condition, the guard report and the `symfony/*` comparison by minor in its README and its upgrade notes | `Architecture/VersionMixLimitIsDocumentedTest` | coded |
| The guard compares only sets with a `middag-io/*` package, so a plugin alone on Moodle 5.1 or newer raises no error; polyfills, contracts and `dev_requirement` entries are not compared; an unreadable third-party set does not hide a difference | `Runtime/LibraryVersionMixTest` (`aSinglePluginOnMoodle51RaisesNoError`, `polyfillsAndContractsAreNotCompared`, `anUnreadableThirdPartySetDoesNotHideAMix`) | coded |
| The listener records the request it wrote for, by identity, and builds the page on `kernel.view` at priority 8 from the event's request; a sub-request, a guest plugin's request or a duplicated request throws a `LogicException` that names the route, before the shared props are read | `Runtime/InertiaListenerRegistrationTest` (`theListenerRecordsItsRequestByIdentity`, `thePageIsBuiltOnKernelViewAt8`, `anUnrecordedRequestThrowsAndNamesTheRoute`, `aDuplicatedRequestThrows`) | coded |
| `reset()` clears and unbinds the facade slot and keeps the builder | `Runtime/ContainerFactoryResetTest` | coded |
| `MoodleBootstrap` is `final`, `@api`, implements `BootstrapInterface`, has no static `register()`, answers `platform()` with `moodle` and `getProjectRoot()` with the component's `basePath()` | `Runtime/MoodleBootstrapShapeTest` (`implementsBootstrapInterface`, `hasNoStaticRegister`, `platformIsMoodle`, `projectRootIsTheComponentDirectory`) | coded |
| The bootstrap kit: `configure()` on a fresh builder throws nothing and the result compiles with the framework passes | `Runtime/MoodleBootstrapConformanceTest` (extends `BootstrapConformanceTestCase`) | coded |
| `configure()` binds authentication, capability, CSRF, login policy, config, connection, transaction manager, logger, view, component context, maintenance gate, response emitter, the library version notice and the Inertia configuration to their Moodle adapters, and the result compiles with the framework passes | `Runtime/MoodleBootstrapRegisterTest` (`bindsEveryPort`, `compilesWithTheFrameworkPasses`) | coded |
| `configure()` binds the translator, `ViolationKeyMap` (private, swappable by id), the user context middleware and the mail transport | `Runtime/MoodleBootstrapRegisterTest` (`bindsTheGuardMailTransportTranslatorAndViolationKeyMap`, `aPluginSwapsTheViolationKeyMapById`) | coded |
| `configure()` binds the outbound destination guard | `Runtime/MoodleBootstrapRegisterTest` (`bindsEveryPort`, `bindsTheGuardMailTransportTranslatorAndViolationKeyMap`, `compilesWithTheFrameworkPasses`; MDL-028 items 2-9) | coded |
| The tagging pass runs at priority 50 and tags `CommandSerializer::class` `middag.host_entry`; the checking pass runs at priority 5 after a module pass that tags a recurring command; the order of steps 2 and 3 does not change the result | `Runtime/MoodleBootstrapCompilerPassTest` (`theTaggingPassRunsAt50`, `theCheckingPassRunsAt5AfterAModulePass`, `itTagsTheCommandSerializer`, `theStepOrderDoesNotMatter`) | coded |
| `configure()` binds no cache adapter; the consumer root defines `cache.app` as `MoodleMucAdapter(component, area)` | `Runtime/CacheAreaBindingTest` (`configureBindsNoCacheAdapter`, `theRootDefinesCacheAppWithComponentAndArea`) | coded |
| `configure()` tags `CommandSerializer::class` `middag.host_entry`, and a boot yields `CommandSerializer::class`, `RecurringCommandCatalog` and `messenger.bus.default` through `get()` | `Runtime/MessengerHostEntriesTest` (MDL-027) | coded |
| The failure transport factory and the failure table check (MDL-027) | `Runtime/FailureTransportRequiredTest` (MDL-027) | coded |
| `MoodleCapabilityMap` is consumer-supplied; a build without it fails and names the checker and the map | `Runtime/MoodleCapabilityMapWiringTest` | coded |
| Bindings are private and the logger keeps the `middag.host_entry` tag | `Runtime/MoodleBootstrapVisibilityTest` (`everyBindingIsPrivate`, `theLoggerKeepsTheHostEntryTag`) | coded |
| No `moodle.*` synthetic service exists | `Architecture/NoSyntheticMoodleServicesTest` | coded |
| No definition argument holds a `$CFG` value; `kernel.debug` is the one build-time read and it comes from `MoodleContainerCache::debug()` | `Runtime/ContainerDumpHoldsNoConfigTest` (`noDefinitionArgumentHoldsAConfigValue`, `kernelDebugComesFromTheCache`) | coded |
| `KernelPasses::register()` reaches the event registrar; `Kernel::dispatch()` without `event_dispatcher` throws `LogicException` naming the registrar and the exception is not wrapped | `Runtime/KernelDispatchTest` (`aMissingDispatcherNamesTheRegistrar`, `theLogicExceptionIsNotWrapped`), `Runtime/EventRegistrarWiringTest` | coded |
| Kernel creation binds the facade slot and then runs each module's `register()` and `boot()` | `Runtime/KernelInitOrderTest` | coded |
| A module of another plugin that fails is left out, one of the plugin stops it, and the policy that the plugin registers wins | `Runtime/ModuleFailureTest` | coded |
| The errors of the adapter are told with the ones of the framework, and the boot that compiles names what production left out | `Runtime/StartTellsEverythingTest` | coded |
| `FacadeLoader` reads the declared directories, defaults to `classes/facade` and has no fixed `extensions/` scan or cache; it keys by the declared short name, counts the same class once and refuses two classes with one short name | `Runtime/Loader/FacadeLoaderDirectoriesTest` (`readsOnlyTheDeclaredDirectories`, `defaultsToClassesFacade`, `thereIsNoFixedExtensionsScan`, `refusesTwoClassesWithTheSameShortName`, `theSameClassFoundTwiceCountsOnce`, `keysByTheDeclaredShortNameNotTheFileName`) | coded |
| The library ships no concrete facade and no facade base | `Architecture/NoConcreteFacadeTest`, `Architecture/NoFacadeBaseInTheLibraryTest` | coded |
| Each plugin's facade base has its own slot, bound after the compile; no code reads or writes `HostContext` | `Runtime/Facade/MoodleFacadeSlotTest`, `Architecture/NoHostContextAccessTest` | coded |
| `swap()` and `Kernel::swap()` rebind the facade root, `get()` and an action argument; they refuse a non-accessor and a wrong type; an object built before the swap keeps the original | `Runtime/Facade/MoodleFacadeSwapTest` (`aSwapReachesTheFacadeAndKernelGet`, `aSwapReachesAnActionArgument`, `aNonAccessorIsRefused`, `aWrongTypeIsRefused`, `aServiceBuiltBeforeKeepsTheOriginal`), `Runtime/KernelSwapTest` | coded |
| Discovered controllers are services tagged by autoconfiguration, the `RouteLoader` registers no definition, and a route to an undiscovered controller fails with the framework's error; no resolver reads the container by id | `Runtime/Composition/DiscoveredControllersAreServicesTest`, `Http/Routing/RouteLoaderRegistersNoDefinitionTest`, `Architecture/NoContainerResolverTest` | coded |
| Services are private by default; accessors and `middag.host_entry` ids are public; the library ships no visibility pass | `Runtime/HostVisibilityTest` (`everythingIsPrivateByDefault`, `accessorsAndHostEntriesArePublic`), `Architecture/NoOwnVisibilityPassTest` | coded |
| `get()` of a private service throws `ServiceNotFoundException` whose message names `middag.host_entry` | `Runtime/KernelGetVisibilityTest` (`aPrivateServiceThrowsNotFoundAndCitesTheTag`) | coded |
| An id exported to Moodle's DI carries `middag.host_entry` and resolves through its plugin's kernel; an untagged export fails at first resolution with the tag in the message | `Support/DiBridgeHostEntryTest` | coded |
| Moodle hints map as the table says; `MIDDAG_ENV` overrides; no plugin configuration key is read; `#[When('dev')]` registers a service when `$CFG->debugdeveloper` is true | `Shared/Util/MoodleEnvironmentTest` (`behatIsTest`, `debugdeveloperIsDev`, `noHintIsProd`, `theEnvironmentVariableWins`, `whenSeesTheMoodleHint`) | coded |
| The framework contracts: `ServiceDiscovery::register()` discovers `classes/` through `sourceDirectory`; `Environment::reportHostHint()` feeds `getEnvironment()` | `Runtime/FrameworkRequirementsTest` (`discoveryReadsTheClassesDirectory`, `theHintReachesGetEnvironment`) | coded |
| `MoodleContainerCache` is the only code that names the dump path, the dump class and the debug flag | `Architecture/NoDumpCodeOutsideTheCacheClassTest` | coded |
| The dump key is the component, the plugin version on disk, the environment and the debug flag, and nothing else; during an upgrade the boot selects the dump of the disk version; an install has a non-empty version | `Runtime/ContainerDumpKeyTest` (`theVersionChangesTheKey`, `theEnvironmentChangesTheKey`, `theDebugFlagChangesTheKey`, `nothingElseChangesTheKey`, `theDiskVersionIsTheKeyDuringAnUpgrade`, `anInstallHasANonEmptyVersion`) | coded |
| The dump lives under `$CFG->localcachedir`, never in the plugin directory or `$CFG->cachedir`; an unwritable directory fails the boot and does not fall back; the directory and the file take Moodle's permissions | `Runtime/ContainerDumpLocationTest` (`underLocalcachedirOutsideThePluginDirectory`, `anUnwritableDirectoryFailsTheBoot`, `theDumpTakesMoodlesPermissions`), `Architecture/NoDumpInPluginDirectoryTest` | coded |
| `purge_caches()` with the default options removes the dump; a selective purge without `other` keeps it; the next request recompiles | `Integration/ContainerDumpPurgeTest` (`aFullPurgeRemovesTheDumpAndASelectiveOneKeepsIt`) | coded |
| On a cluster with a per-node `localcachedir`, each node compiles its own dump and never reads another node's; a node that missed a purge removes its directory through `localcachedirpurged` | `Integration/ContainerDumpClusterTest` (`eachNodeCompilesItsOwnDump`, `aNodeNeverReadsAnotherNodesDump`, `aMissedPurgeIsAppliedOnTheNextCall`) | coded |
| The dump is written atomically and, with debug on, refreshes when a source file changes; with debug off it is trusted, and a code change without a version change keeps the old dump until a purge | `Runtime/ContainerDumpFreshnessTest` (`theDumpIsWrittenAtomically`, `debugRefreshesOnASourceChange`, `noDebugTrustsTheDump`, `aCodeChangeWithoutAVersionChangeKeepsTheDumpUntilAPurge`) | coded |

## Consumer impact

- **middag-io/moodle consumers (plugins):**
  - add a plugin `Kernel` class over the library's base kernel and one composition-root class with `exportToMoodleDi()` and `build()` in the shape above, declare `PluginFacade`, `PluginHookFacade` and `PluginModel` for the plugin's own slots, require the Composer autoloader at file scope in those files and in `lib.php`, and make `index.php`, `lib.php` callbacks, task classes and the privacy provider call only static methods of the plugin's `Kernel`; no `db/*.php` file calls it;
  - build `new MoodleBootstrap($component, failureTable: ...)` with `MoodleHostContext::fromComponent()`, supply a `MoodleCapabilityMap`, define `cache.app` over the plugin's own area (the cache area binding) and, for each id a callback or an export reads, tag the definition `middag.host_entry`;
  - let `MoodleContainerCache` load and dump the container, and write no dump path, class name or `ConfigCache` of their own;
  - call no `require_login()` in route code and register no `moodle.*` services; read Moodle's globals through adapters, and read no process-wide `HostContext`;
  - gate every user callback with `decideForAction()`, and wrap an interface callback with `HostCallback::forInterfaceCallback()` and an observer with `HostCallback::forObserver()`;
  - register the DI exports in the `di_configuration` hook callback, redefine the `InertiaConfiguration` id or add tagged shared-props providers in `build()` only when the defaults of `MoodleBootstrap::configure()` do not fit (the framework registers `InertiaRequestListener`), and return `new MoodleLibraryVersionCheck(Kernel::class)` from the plugin's `<component>_status_checks()` callback;
  - bundle the same `middag-io/*` versions and the same minor of every `symfony/*` package the guard compares as any other framework-based plugin on the site: the kernel reports a mix and the status report shows it to administrators;
  - declare the facade directory if the layout is not `classes/facade`, and extend the plugin's own facade base for each facade;
  - the compiled container is dumped under `$CFG->localcachedir`; the first request after a purge, on each node, compiles it again, and a release that changes code without a version change asks the operator to purge caches.
- **The Moodle boilerplate:**
  - ships its own plugin `Kernel` class, its own composition root (`Bootstrap` in the boilerplate) in this shape, its own slot classes and no copy of a container bootstrap;
  - tags its host entries `middag.host_entry`, keeps its controllers as discovered services and calls only static methods of its `Kernel` from its entry files;
  - has no concrete facade for domain use and no `getService()` call.
- **The demo's Moodle shell:**
  - shows the composition root, the build order, the cache area binding and the entry lines of this record in one page, and the closed table of callbacks with one gated user callback and one system task;
  - shows `get()` of a private id failing with the tag in the message, a facade swap in a test and a two-plugins-in-one-process test.

## Amendments

- **2026-12-06.** `Runtime\Kernel`, `Runtime\Loader\FacadeLoader` and `Runtime\MoodleComponentNameResolver` are `@api`, no longer `@experimental`: middag-io/framework 2.0.0-rc.14 promotes their ports to `@api` and retires the experimental tier (MDL-002).
- **2026-12-06.** `FacadeLoader::getDefinitions()` keys each facade by the short name its class declares (`ReflectionClass::getShortName()`), not by the file name. The same class found twice counts once; two different facade classes with the same short name, across the declared directories, throw `LogicException` naming both, as the framework's `FacadeLoaderInterface` requires since 2.0.0-rc.14. Before, the first class found was kept in silence.
- **2026-12-06.** For the lifecycle points `HostKernelInterface` leaves host-defined in framework 2.0.0-rc.14, Moodle's choice is: `init()` throws `KernelBootException` on a boot failure and keeps it for the process, so a later call of that plugin rethrows the same exception (`isRepeat()` true); `container()` before `init()` boots the kernel lazily; `handle()` runs only from the serving plugin's host entry, once, and throws `LogicException` anywhere else. The `Runtime\Kernel` docblock states the same.
- **2026-12-07.** With framework 2.0.0-rc.16, the slot check moves into the framework: `MoodleBootstrap` takes the plugin's facade base (`facadeBase:`) and sets `middag.facade_base`, and `FacadeSwapPass` refuses a facade on the default slot or on another plugin's at the compile. `checkFacadeSlots()` is removed (`@api` break): a composition root drops its call and passes `facadeBase:` instead. The check now also refuses another plugin's slot, which `checkFacadeSlots()` did not.
- **2026-12-07.** `MoodleBootstrap::checkFacadeSlots()`, which this record already described, is implemented as `@api`: the composition root calls it with the facade classes it hands to `KernelPasses::register()`, and it throws `LogicException` for one on the default slot. `KernelPasses::register()` checks no slot, so without the call nothing refused such a facade on the Moodle build path.
- **2026-12-07.** The first boot checks that the container holds `middag.facade_base` equal to the kernel's `facadeBase()`: a composition that left `facadeBase:` out of `MoodleBootstrap` compiled without the framework's slot check and ran.
- **2026-12-28.** A module of another plugin that fails no longer stops the plugin; the compile tells every error at once; and the log names what production left out.
- **2026-12-28.** `configure()` binds `TransactionManagerInterface` to `TransactionManager`, as this record said and the code did not. A binding of the plugin stays.
- **2026-12-28.** The bootstrap comes before `FrameworkDefaults::register()` in the root, as the framework asks of a host; the example and the build order said the opposite. In that opposite order the bootstrap took the framework's defaults for a choice of the plugin: the input time zone stayed UTC, a log line did not say who acted, its version and environment stayed `unknown`, and the cache did not know of an open transaction. Both orders now give the same services. A log line asks the plugin's user context through the framework's `ActingUser`, so queued work names the person of the message, also when the plugin binds the context after `configure()` (`Runtime\Container\MoodleLogTracePass`). Test: `Runtime/Composition/BothOrdersTest`.
- **2026-12-28.** `MoodleLogTracePass` gives `LogTrace` the person who acts through the framework's `LateService`: asked at the first line, by a weak reference. Before, who kept a logger after `Kernel::resetAll()` kept the whole container. A logger that outlives its container writes the line without who acted. Test: `BothOrdersTest::whoKeepsTheTraceOfTheLogDoesNotKeepTheContainer`.
- **2026-12-29.** A plugin that did not start answers 503 from `handle()`, `handleReturning()` and `handleRequest()`, with `Retry-After` and no word about the cause: a page when the browser asks for HTML or for an Inertia visit, the error envelope otherwise. Before, the exception reached Moodle, which prints its text to the visitor. For the same reason the text of `KernelBootException` has the cause only in a command. One critical line for each failure, as in a callback. Tests: `KernelHandleTest`, `KernelBootExceptionTest`.
- **2026-12-29.** While Moodle is installed or updated, every call of the plugin's `Kernel` throws `KernelBootException`, also where it had started. It is not kept, so the same process starts the plugin after the update, and it writes no line. `MoodleMaintenanceGate` says when: during the first install; or while `$CFG->upgraderunning`, which is a time, is not past, or the process is the one of an update with no maintenance (`CLI_UPGRADE_RUNNING`), as long as a version is still to be written. The last condition is there because Moodle reads the settings of the plugins at the end of an update, before it takes the mark away. Test: `MoodleMaintenanceGateCoverageTest`, `KernelHandleTest::whileMoodleIsUpdatedThePluginDoesNotStartAndStartsAfterIt`.
- **2026-12-29.** The first compile calls `ErrorReports::warnWithoutDestination()`, so a plugin with the reports on and no destination says it in the log. A warm boot does not repeat it. Test: `ModuleFailureTest::theStartLooksAtTheToolOfErrorsOnce`.
- **2026-12-31.** `MoodleEnvironmentHint` is `@internal`: only the kernel calls it, and a plugin asks the framework's `Environment`.
