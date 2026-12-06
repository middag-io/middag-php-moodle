---
title: 'Typed definitions for the Moodle plugin static files: the ten Definition classes, used by hand inside db/*.php'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [files, definitions]
deciders: [leadership]
decision: 'The ten Definition classes are the OSS base for the plugin static files: a plugin writes its db/*.php by hand, builds the definitions in them and assigns what toMoodleArray() returns; the library writes no plugin file, and file areas are served at request time through a handler that decides access.'
related: [MDL-002, MDL-005, MDL-007, MDL-008, MDL-011, MDL-015, MDL-026, middag-php-framework:FW-015]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-016: Typed definitions for the Moodle plugin static files: the ten Definition classes, used by hand inside db/*.php

## Context

Moodle reads a family of PHP array files from each plugin: capabilities, caches, hooks, message providers, web services and more. Written as bare arrays, they drift from the code that relies on them, they carry no types, and their shape changes with the Moodle version. A plugin author who writes them by hand wants typed objects that check the values, apply a Moodle version range, and return exactly the array Moodle expects.

File areas raise a second question: who may download a file. That decision cannot be a static file. It is made at request time.

## Decision

1. **Ten typed classes, `@api`.** The namespace `Middag\Moodle\Definition` holds `CapabilityDefinition`, `CacheDefinition`, `HookDefinition`, `MessageDefinition`, `ServiceDefinition`, `WebServiceDefinition`, `LangDefinition`, `CheckDefinition`, `EventDefinition` and `FileAreaDefinition`. Each is `final readonly` and implements `DefinitionInterface`: `toMoodleArray(string $pluginName): array`, `isCompatible(string $moodleVersion): bool` and `getName(): string`. They stay `@api`; none is `@internal`.
2. **Where each one goes.**

   | Class | What `toMoodleArray()` returns | Plugin file |
   |---|---|---|
   | `CapabilityDefinition` | one entry of `$capabilities` | `db/access.php` |
   | `CacheDefinition` | one entry of `$definitions` | `db/caches.php` |
   | `HookDefinition` | one entry of `$callbacks` | `db/hooks.php` |
   | `MessageDefinition` | one entry of `$messageproviders` | `db/messages.php` |
   | `ServiceDefinition` | one entry of `$functions` | `db/services.php` |
   | `WebServiceDefinition` | one entry of `$services` | `db/services.php` |
   | `LangDefinition` | the `$string` map of a locale | `lang/<locale>/<plugin>.php` |
   | `CheckDefinition` | the class name and type of a check | read at run time by the plugin's `lib.php` callbacks, not a `db/` file |
   | `EventDefinition` | the `crud`, `edulevel` and `objecttable` of an event class | read by the plugin's event class, not a `db/` file |
   | `FileAreaDefinition` | the context level and preview support of a file area | read by the plugin's file-serving callback, not a `db/` file |

3. **Used by hand.** A plugin writes its own `db/*.php`. The file builds the definitions, drops the ones that are not compatible with the running Moodle with `isCompatible()`, and assigns `toMoodleArray()` for each of the rest. The library writes no plugin file, runs no build step and ships no tool that writes plugin files. Producing these files automatically is outside this library. These files boot no kernel: Moodle includes them during install and upgrade and on admin pages, where a product's kernel does not belong (MDL-026), and the definitions are plain objects that need none (item 6).
4. **Example, `db/access.php`.**

   ```php
   <?php
   // local/example/db/access.php, written by hand.
   defined('MOODLE_INTERNAL') || die();

   use Middag\Moodle\Definition\CapabilityDefinition;
   use Middag\Moodle\Domain\Context\Enum\ContextLevel;
   use Middag\Moodle\Security\Enum\CapabilityRisk;
   use Middag\Moodle\Security\Enum\CapabilityType;

   $definitions = [
       new CapabilityDefinition(
           name: 'view',
           archetypes: ['manager', 'editingteacher'],
           type: CapabilityType::Read,
           context: ContextLevel::System,
       ),
       new CapabilityDefinition(
           name: 'manage',
           archetypes: ['manager'],
           type: CapabilityType::Write,
           context: ContextLevel::System,
           risk: CapabilityRisk::Config,
       ),
   ];

   $capabilities = [];
   foreach ($definitions as $definition) {
       if ($definition->isCompatible(moodle_major_version())) {
           $capabilities[$definition->getQualifiedName('local_example')] = $definition->toMoodleArray('local_example');
       }
   }
   ```

   Moodle loads `$capabilities` from that file at install and upgrade (`lib/accesslib.php` `load_capability_def()`). The array for `view` is:

   ```php
   [
       'riskbitmask' => 1,                       // CapabilityRisk::Spam, the default
       'captype' => 'read',
       'contextlevel' => 10,                     // ContextLevel::System
       'archetypes' => ['manager' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW],
   ]
   ```

5. **Version ranges.** `minMoodle` and `maxMoodle` are optional strings on a definition. `isCompatible()` compares them with `version_compare()`, so a definition that exists only from Moodle 5.1 is dropped by the hand-written file on 4.5 instead of failing there.
6. **Definitions are plain objects.** They read no global, call no Moodle function and run without a Moodle bootstrap, so a plugin tests the array it will return with an ordinary PHPUnit case.
7. **File areas are not served from a static file.** A `FileAreaDefinition` declares an area, but serving a file is decided at request time. The plugin's `pluginfile` callback is a "user" callback (MDL-026): it asks `decideForAction()` on its product's own `Kernel` class (which reads the requirements of a named domain action with `AccessRequirementReader` and calls `AccessGate::decide()`), and only then resolves the area's handler and serves the file (MDL-008).
8. **Settings are the documented runtime exception.** Admin settings are resolved at run time, not declared in a static file (MDL-011).

## Symfony reference

No Symfony component produces these arrays: they are Moodle's own PHP files. The style the definitions follow is a hand-written PHP file that returns typed configuration, as a Symfony `config/services.php` does with `ContainerConfigurator` (`symfony/dependency-injection` `Loader/Configurator/ContainerConfigurator.php`, `tagged_iterator()` helper of that style: 7.4 v7.4.25 `:147`, 8.1 v8.1.13 `:152`).

Moodle host references, 4.5 and 5.3 (paths under the Moodle root; on 5.3 under `public/`):

| Fact | File | 4.5 | 5.3 |
|---|---|---|---|
| `db/access.php` is loaded and `$capabilities` is read | `lib/accesslib.php` `load_capability_def()` | :2102-2114 | :2102-2114 |
| Capabilities are written from it | `lib/accesslib.php` `update_capabilities()` | :2304 | :2304 |
| `db/caches.php` is collected from every plugin | `cache/classes/config_writer.php` | :527-534 | :527-534 |
| `db/hooks.php` is collected from every plugin | `lib/classes/hook/manager.php` | :360-369 | :360-369 |
| `db/messages.php` is included to send a message | `lib/messagelib.php` | :365-369 | :363-367 |
| `db/services.php` is read by the external-function updater | `lib/upgradelib.php` `external_update_descriptions()` | :1193-1196 | :1235-1238 |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| `CheckDefinition`, `EventDefinition` and `FileAreaDefinition` return metadata that is not a `db/` array. | Moodle's Check API, event classes and `pluginfile` callback have no static file; the plugin code reads these definitions at run time. |
| Settings are not covered by a definition class. | They are resolved at run time (MDL-011). |
| File serving is not declared statically. | Access is a request-time decision of the gate and the handler (item 7). |
| `CacheDefinition` defaults `simpleKeys` to `true`. | Keys made only of `a-zA-Z0-9_` allow it (`cache/classes/definition.php:544` on 4.5 and 5.3); an area whose keys are not simple declares `simpleKeys: false`. |

## Tests that prove it

All tests live under `tests/` of `middag-io/moodle`.

| Clause | Test | State |
|---|---|---|
| Item 1: the ten classes exist, are `final readonly`, `@api` and implement `DefinitionInterface` | tests/Definition/DefinitionSurfaceTest | coded |
| Item 2: each definition renders the array of its table row | tests/Definition/CapabilityDefinitionTest, tests/Definition/CacheDefinitionCoverageTest, tests/Definition/HookDefinitionCoverageTest, tests/Definition/MessageDefinitionCoverageTest, tests/Definition/ServiceDefinitionTest, tests/Definition/WebServiceDefinitionCoverageTest, tests/Definition/LangDefinitionTest, tests/Definition/CheckDefinitionCoverageTest, tests/Definition/EventDefinitionCoverageTest, tests/Definition/FileAreaDefinitionCoverageTest | coded |
| Item 3: the library writes no plugin file (no class under `src/` writes into a plugin directory) | tests/Architecture/NoPluginFileWriterTest | coded |
| Item 4: the `db/access.php` example loads in a Moodle test site and its `$capabilities` equals the array shown | tests/Integration/AccessFileExampleTest (theExampleBuildsTheArrayTheAdrShows) | coded |
| Item 5: `isCompatible()` honours `minMoodle` and `maxMoodle` | tests/Definition/DefinitionVersionRangeTest | coded |
| Item 6: definitions run without a Moodle bootstrap | tests/NoHost/DefinitionsWithoutMoodleTest | coded |
| Item 3: no `db/*.php` file of a plugin calls its kernel, and each loads with no composition (MDL-026) | tests/Integration/DbFilesNeverBootTest | coded |
| Item 7: the plugin's file-serving callback checks access before it serves anything, and a refused request serves nothing | tests/Integration/PluginfileGateTest | coded |
| Item 8: settings are resolved at run time, not from a definition | tests/Settings/SettingsResolverRuntimeTest | coded |

## Consumer impact

- **middag-io/moodle consumers (products):**
  - write each `db/*.php` by hand in the shape of item 4 and keep the definitions next to the code they describe;
  - the plugin's `pluginfile` callback calls its product's `Kernel::decideForAction()` and asks the gate before the handler; no `db/*.php` file calls the kernel.
- **Moodle boilerplate:**
  - uses the manual pattern in at least one `db/*.php` (its `db/access.php`) and ships a test that compares the array built by the definitions with the expected array;
  - ships its `pluginfile` callback with the gate check.
- **Demo's Moodle shell:**
  - declares its capabilities and its cache area with `CapabilityDefinition` and `CacheDefinition` in hand-written `db/access.php` and `db/caches.php`, and shows the resulting arrays on its documentation page.
