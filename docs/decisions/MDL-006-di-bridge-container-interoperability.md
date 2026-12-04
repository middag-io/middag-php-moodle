---
title: 'One-way, curated bridge to the Moodle DI container'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [di, runtime]
deciders: [leadership]
decision: 'The framework container stays separate from core\di and private by default; the only ids exported to Moodle''s DI are those tagged middag.host_entry that the consumer registers through DiBridgeSupport in its di_configuration hook callback, without booting its kernel, and the adapter registers no moodle.* service.'
related: ['middag-php-framework:FW-012', 'middag-php-framework:FW-015', 'middag-php-framework:FW-022', MDL-001, MDL-005, MDL-017, MDL-026]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-006: One-way, curated bridge to the Moodle DI container

## Context

Since Moodle 4.4, Moodle has its own PSR-11 container (`core\di`), filled through the `di_configuration` hook. The framework has its own compiled container, built by the consumer's composition root and private by default (MDL-026). Other plugins on the same site may want to receive a consumer's services through Moodle's container. The question is how the two containers relate, and which services cross.

Four answers fail:

- No bridge: the containers stay isolated and other plugins build services by hand.
- A two-way bridge, where adapter and framework code also resolve Moodle services from `core\di`: the framework would depend on the internals of Moodle's container.
- One container replacing the other: the framework container is compiled and dumped, and Moodle's is built by Moodle.
- Exporting every public service: public is a host-visibility decision (MDL-026), not an export list.

## Decision

- The framework container and `core\di` stay separate. The framework container is built, compiled and dumped by the consumer's composition root exactly as MDL-026 describes.
- The bridge works in one direction only. The consumer declares the `di_configuration` hook callback in its `db/hooks.php`, and the callback is a static method of its composition root, `MoodleComposition::exportToMoodleDi(di_configuration $hook)`. It calls `DiBridgeSupport::registerExport(string $component, string $id, Closure $factory)` for each exported id and then `DiBridgeSupport::configure($hook, string $component)`, which adds the services registered for that component with `add_definition()`, so the callback of each product adds only its own exports. That method does not boot a kernel: Moodle builds `core\di` and fires the hook inside `config.php`, before any entry, so a kernel booted there would run for every request of the site, whichever plugin it serves. The factory each export registers calls `Kernel::get($id)` on its own product's `Kernel` class when Moodle resolves the id, so the kernel is built on the first resolution and a product reads only its own container, in any process (MDL-026, "Two products in one process"). A boot failure in the factory throws to the plugin that asked for the service (MDL-026, rule 4).
- The export registry is keyed by component and then by id. `core\di` has one key, the id, and its builder keeps the last definition added (`di_configuration::add_definition()` passes it to `addDefinitions()` with no check), so `configure()` never adds an id that another component already added in this process, nor one the component registered twice: the first registration stays, the second is skipped and logged at `error` through `ErrorLogLogger` (MDL-028) with the id and the component that kept it, and `getExportedServiceIds()` of the skipped component does not report it. The callback runs inside `config.php` in every request of the site, so a collision never throws. A product exports ids of its own namespace; an id of a shared library or of a PSR interface is not exported.
- The adapter ships no export of its own, and nothing is exported automatically. `getExtensionExports()` does not exist.
- An exported id is a host entry: its definition is tagged `middag.host_entry`, which is how the framework's `HostVisibilityPass` makes it public. The factory a consumer registers resolves the id through its product's `Kernel::get()`. An export whose definition lacks the tag fails at the first resolution, with the not-found message of MDL-026 that names the tag. Nothing else becomes public because of an export.
- The adapter registers no `moodle.*` service. Moodle's globals are read by the adapters at call time, never exposed as container services, and never exported.
- In the other direction there is no bridge. When adapter code needs a Moodle service, it reaches it through a support wrapper and never through `core\di`. No file under `src/` resolves a service from `core\di`.
- The bridge has no availability switch: the hook exists on every supported Moodle, and `DiBridgeSupport::isAvailable()` does not exist.
- An export that Moodle's builder rejects is traced and skipped. It does not stop the other exports. The ids that survive are the ones `getExportedServiceIds()` reports, and only after `configure()` ran.

## Symfony reference

The bridge uses no Symfony class: it adds definitions to Moodle's container. The rules that decide what may cross are the visibility rules of the Symfony container.

| Concern | Package and file | 7.4 (v7.4.25) | 8.1 (v8.1.13) |
|---|---|---|---|
| A compiled container removes a private service that nothing injects, so an export needs a public service | `symfony/dependency-injection Container.php` (`get()`, the removed-or-inlined message) | `:201`, `:243` | `:202`, `:244` |
| The not-found exception is a PSR not-found exception | `Exception/ServiceNotFoundException.php` | `:21` | `:21` |
| Definition visibility | `Definition.php` (`setPublic()`, `isPublic()`) | `:552`, `:564` | `:559`, `:571` |

| Moodle host fact | File | 4.5 | 5.3 |
|---|---|---|---|
| The DI hook class and `add_definition()` | `lib/classes/hook/di_configuration.php` | `:31`, `:76` | `:31`, `:76` |
| `core\di` and its container | `lib/classes/di.php` | `:28`, `:37` | `:28`, `:37` |
| Moodle builds `core\di` and fires `di_configuration` inside `config.php` | `lib/setup.php`; `lib/classes/di.php` | `:1213`; `:144` | `:1212`; `:193` |

## Deliberate exceptions

- **The exported set is a manual list that the consumer keeps.** Exporting every public service would make host visibility and the Moodle DI surface the same set, and a facade accessor would leak into other plugins.
- **A rejected export is traced and skipped, not raised.** One bad export must not hide the others, and `getExportedServiceIds()` is the check that an id arrived.
- **No resolution from `core\di` inside `src/`.** The adapter reaches Moodle's services through its own support wrappers, so the framework never depends on the shape of Moodle's container.

## Tests that prove it

| Clause | Test (under `tests/` of middag-io/moodle) | State |
|---|---|---|
| Exports are added only after `di_configuration` fires and a failing export is isolated | `Support/DiBridgeSupportCoverageTest` | coded |
| The hook callback registers the exports without booting a kernel, and the factory builds the kernel at the first resolution, against the real `core\di` | `Support/DiBridgeHookTimingTest` (`theHookCallbackRegistersWithoutBooting`, `theFactoryBootsOnFirstResolution`) | planned |
| An exported id is tagged `middag.host_entry`, resolves through its product's kernel, and an untagged export fails at the first resolution with the tag in the message | `Support/DiBridgeHostEntryTest` (`aTaggedExportResolves`, `anUntaggedExportNamesTheTag`) | planned |
| The adapter ships no export, no `getExtensionExports()` and no `isAvailable()` | `Support/DiBridgeSupportShapeTest` (`noExportByDefault`, `noExtensionExportsMethod`, `noIsAvailableMethod`) | planned |
| With two products in one process, each export resolves through its own product's kernel and no export reads the other product's container; each `configure()` adds only its component's exports; an id exported by two products, or twice by one, keeps the first registration against the real `core\di`, and the log names the id and the product that kept it | `Support/DiBridgeTwoProductsTest` (`eachExportResolvesThroughItsOwnKernel`, `noExportReadsAnotherProductsContainer`, `theSecondConfigureAddsOnlyItsOwn`, `aRepeatedIdIsSkipped`, `anIdExportedByTwoProductsKeepsTheFirst`, `theCrossProductCollisionNamesTheIdAndTheProductThatKeptIt`) | planned |
| The adapter registers no `moodle.*` service and exports none | `Architecture/NoSyntheticMoodleServicesTest` | planned |
| No file under `src/` resolves a service from `core\di` | `Architecture/NoCoreDiResolutionTest` | planned |

## Consumer impact

- **middag-io/moodle consumers (products):**
  - list the services other plugins may receive, declare a `di_configuration` callback in `db/hooks.php` that calls `MoodleComposition::exportToMoodleDi()`, register each there with `DiBridgeSupport::registerExport()` under the product's component, with a factory that calls the product's `Kernel::get($id)`, and tag each definition `middag.host_entry`; the callback boots nothing and exports only ids of the product's own namespace;
  - read no `moodle.*` service and read Moodle's globals through an adapter;
- **The Moodle boilerplate:**
  - exports one example service this way, so a developer sees the hook callback, the registration and the tag together;
  - registers no `moodle.*` service.
- **The demo's Moodle shell:**
  - shows an export read through `\core\di::get_container()` from a second plugin's code, and the failure message of an untagged export.
