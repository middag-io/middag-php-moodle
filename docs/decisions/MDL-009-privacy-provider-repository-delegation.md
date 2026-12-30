---
title: 'Privacy provider: a thin adapter that delegates to a repository and to tagged providers, and lets failures propagate'
status: accepted
date: 2026-12-04
last-updated: 2026-12-30
lang: en
domains: [moodle, privacy]
deciders: [leadership]
decision: 'The Moodle privacy provider is a thin static adapter that delegates to one PrivacyRepositoryInterface and to the PrivacyProviderInterface services collected by tagged_iterator, and any failure is logged and rethrown so that Moodle reports the component as failed.'
related: [MDL-001, MDL-026, MDL-028, middag-php-framework:FW-022]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-009: Privacy provider: a thin adapter that delegates to a repository and to tagged providers, and lets failures propagate

## Context

Moodle's Privacy API calls static methods on one class of the plugin, `classes/privacy/provider.php`: it asks for the contexts that hold a user's data, exports data, and deletes data for a user or for a whole context. The plugin's data lives in repositories and in modules that other teams own, so the provider class has to delegate and must not hold queries.

How a failure is handled decides whether a request is honest. Moodle's privacy manager wraps every component callback in a `try` and, on a throwable, prints a debugging notice and tells its observer that the component failed (`privacy/classes/manager.php` `handled_component_class_callback()` and `component_class_callback_failed()`, `:609-640` on 4.5 and 5.3). The admin then sees the request as failed for that component and can repeat it. A provider that catches the exception and returns normally makes an erasure request look complete when part of the data is still there.

Two further facts apply:

- A privacy callback is a "system" callback of the callback table in MDL-026: Moodle started it, it reads no request input and it is not gated.
- Services are private by default (FW-022). Code outside the container reads only ids tagged `middag.host_entry`.
- Each framework-based plugin has its own kernel (MDL-026). Moodle asks every installed plugin for its privacy data in one request, so the provider of each plugin must read its own plugin's container and no other.

## Decision

1. `Middag\Moodle\Privacy\PrivacyProvider` (`final`, `@api`) is the delegate behind the plugin's provider class. Its static methods mirror the ones Moodle calls for a request: those of `core_user_data_provider`, `get_contexts_for_userid()`, `export_user_data()`, `delete_data_for_all_users_in_context()` and `delete_data_for_user()`, and those of `core_userlist_provider`, `get_users_in_context()` and `delete_data_for_users()`, with the plugin's `Kernel` class name (`class-string`) as the first argument, plus the metadata helper of item 7. The plugin's own `classes/privacy/provider.php` implements the Moodle interfaces, whose method signatures are fixed, and each method passes its plugin's `Kernel::class` and its arguments to the delegate. The class holds no query and no business rule.
2. **Delegation order.** Each of the six request methods calls the one `PrivacyRepositoryInterface` first, then every `PrivacyProviderInterface` in the order of the tagged iterator, with the same arguments. The repository is read with `$kernelClass::get(PrivacyRepositoryInterface::class)`. `PrivacyRepositoryInterface` and `PrivacyProviderInterface` carry the two userlist methods, `addUsersInContext(userlist)` and `deleteDataForUsers(approved_userlist)`, next to the four of the user data provider. The composition registers it under the id `PrivacyRepositoryInterface::class` as a definition, not as an alias, and that definition carries `middag.host_entry`: an alias carries no tags (FW-022).
3. **Providers by tagged iterator.** The providers are the services tagged `privacy.provider` (the `PrivacyProvider::PROVIDER_TAG` constant). `MoodleBootstrap::configure()` registers the `@internal` service `middag.privacy_providers`, a locator of the services tagged `privacy.provider`, in the order of the tag, that builds each one when it is asked, and tags it `middag.host_entry`. The delegate reads that one service through the kernel it receives. It never calls `findTaggedServiceIds()` at run time and never scans the container. A module adds a provider by tagging its definition; a priority on the tag orders it.
4. **Failure propagates.** A throwable from the repository or from any provider is logged and then rethrown unchanged. The log record carries the operation name, the provider service id and the exception, at `error`, through the container's PSR-3 logger (MDL-028, error log). It carries no user id, no context id and no exported value. A failure does not stop the others: every provider and every place of personal data is asked, each failure has its own record, and the first one is rethrown at the end, so Moodle reports the component as failed and never as complete (amendment of 2026-12-28). For the two requests that only list, Moodle takes no list from a component that failed.
5. **Idempotent operations.** Because Moodle lets an admin repeat a failed request, every repository and provider operation is idempotent: running `delete_data_for_user` again after a partial run finishes the job and never fails for data that is already gone.
6. **Boot.** The delegate does not name a kernel: it receives the plugin's `Kernel` class and reads through its static `get()`. The plugin's `classes/privacy/provider.php` calls the matching static method of `PrivacyProvider` with its own `Kernel::class`, as every system callback does (MDL-026). With two plugins on one site, each plugin's provider reads its own container, so one plugin's export never lists the other's data and neither reads the other's repository. A boot that fails throws and the callback rethrows it, so Moodle's privacy manager reports the component as failed and never receives an empty answer (MDL-026, rule 4 of "Two plugins in one process").
7. **Metadata.** `PrivacyProvider::metadata(collection $collection, array $tables): collection` (`@api`, public static) adds the tables it receives and returns the collection. The plugin's `get_metadata()` passes its own descriptors. The library keeps no static registry, and the method runs no repository and no provider: Moodle asks for metadata on pages that run no composition, and descriptors are plain data.
8. **No gate.** The privacy callbacks read no request input; they do not call `AccessGate::decide()`.

## Symfony reference

Versions: `symfony/dependency-injection` 7.4: v7.4.25, 8.1: v8.1.13. Paths are relative to the package.

| Behaviour used | Path | 7.4 | 8.1 |
|---|---|---|---|
| `tagged_iterator()` helper | `Loader/Configurator/ContainerConfigurator.php` | :147 | :152 |
| `TaggedIteratorArgument` extends `IteratorArgument` | `Argument/TaggedIteratorArgument.php` | :19, :34 | :19, :35 |
| `IteratorArgument` | `Argument/IteratorArgument.php` | :19 | :19 |
| The lazy iterable the container hands to the consumer | `Argument/RewindableGenerator.php` | :17 | :17 |

Moodle host facts, 4.5 and 5.3 (paths under the Moodle root; on 5.3 under `public/`):

| Fact | File | 4.5 | 5.3 |
|---|---|---|---|
| Component callbacks are static methods of the plugin's provider | `privacy/classes/manager.php` `component_class_callback()` | :575 | :575 |
| A throwable is caught, printed and reported to the observer | `privacy/classes/manager.php` | :609-640 | :609-640 |
| Contexts, export, delete entry points of the manager | `privacy/classes/manager.php` | :219, :309, :388, :471 | :219, :309, :388, :471 |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| The tagged iterator is read through one `@internal` service instead of injecting it into the provider class. | Moodle instantiates nothing: it calls static methods on the class, so the class has no constructor to inject into. One host-entry service is the single read. |

## Tests that prove it

All tests live under `tests/` of `middag-io/moodle`.

| Clause | Test | State |
|---|---|---|
| Item 1: the delegate mirrors the six request methods (user data and userlist) with the plugin's `Kernel` class as first argument and holds no query | tests/Privacy/PrivacyProviderShapeTest | coded |
| Item 2: each request method calls the repository first, then every provider in iterator order, with the same arguments | tests/Privacy/PrivacyProviderDelegationOrderTest | coded |
| Item 2: the userlist requests (`get_users_in_context`, `delete_data_for_users`) go to the repository first, then each provider, with the same list | tests/Privacy/PrivacyProviderDelegationOrderTest (`usersInAContextAreAddedRepositoryFirstThenEachProvider`, `deleteForUsersPassesTheSameListToEveryone`) | coded |
| Item 3: providers come from `middag.privacy_providers`, a tagged definition joins and a priority orders it, and no run-time scan of the container happens | tests/Privacy/PrivacyProviderTaggedIteratorTest | coded |
| Item 3: `middag.privacy_providers` is readable by id through the plugin's kernel | tests/Privacy/PrivacyProviderTaggedIteratorTest (`theProvidersServiceIsAHostEntry`) | coded |
| Item 4: a throw from the repository or from a provider is logged without personal data and rethrown unchanged, after the other providers and the places were asked, and a provider that cannot be built does not hide the others | tests/Privacy/PrivacyProviderFailurePropagatesTest | coded |
| Item 4, against Moodle's own manager: the component shows as failed in the observer and the request is not reported complete | tests/Integration/PrivacyManagerSeesFailureTest | coded |
| Item 5: a repeated `delete_data_for_user` after a partial run finishes and does not fail | tests/Privacy/PrivacyProviderIdempotentDeleteTest | coded |
| Item 6: the delegate builds no kernel and takes the plugin's `Kernel` class as its first argument | tests/Privacy/PrivacyProviderNeedsBootTest (`theDelegateBuildsNoKernel`, `theKernelClassIsTheFirstArgument`) | coded |
| Item 7: `metadata()` adds the tables it receives, keeps no static registry and runs no repository or provider | tests/Privacy/PrivacyProviderMetadataTest (`metadataAddsTheGivenTables`, `thereIsNoStaticRegistry`) | coded |
| Item 6: with two plugins in one process each provider answers from its own container; a boot that fails is rethrown | tests/Privacy/PrivacyProviderTwoPluginsTest (`eachProviderReadsItsOwnContainer`, `aBootFailureIsRethrown`) | coded |
| Item 2: the repository is a definition under the interface id, not an alias, and carries `middag.host_entry` | tests/Privacy/PrivacyProviderHostEntryTest | coded |
| Item 8: the privacy callbacks never call the access gate | tests/Privacy/PrivacyProviderNotGatedTest | coded |

## Consumer impact

- **middag-io/moodle consumers (plugins):**
  - the plugin's `classes/privacy/provider.php` delegates to `PrivacyProvider` with its own `Kernel::class`;
  - the composition registers the privacy repository as a definition under `PrivacyRepositoryInterface::class` tagged `middag.host_entry`, and each module that stores personal data tags its `PrivacyProviderInterface` service `privacy.provider`;
  - repository and provider operations are idempotent and throw on a real failure; none catches an exception to return quietly.
- **Moodle boilerplate:**
  - ships the short `classes/privacy/provider.php`, a repository stub and a test that runs an export and a deletion through Moodle's privacy manager, including a failing provider.
- **Demo's Moodle shell:**
  - passes its data table to `PrivacyProvider::metadata()` and tags one provider, so the privacy export lists it.

## Amendments

- **2026-12-28.** Items 3 and 4: a repository, a provider or a place that fails does not stop the others. Before, the first failure ended the request, so the data that the others hold was neither exported nor erased, and a repeat found the same failure first.
- **2026-12-30.** The messages of the plugin are a place of personal data of the library (`middag.messages`, FW-027), registered when the plugin has a failure table. `MoodleStoredMessages` reads the adhoc tasks of the plugin first and the failure table after, in pages, so a task that moves meanwhile is found in one of them. A task that Moodle gave up on counts as failed and is erased under Moodle's own lock of the row; one that will still run is kept. Moodle's tool shows nothing of what an erasure keeps, so the export says it: each message that stays has the reason in one line. Limit: nothing in the failure table says that a message is being repeated. Tests: `tests/Bus/MoodleStoredMessagesTest`, `tests/Integration/StoredMessagesPlaceTest`, `tests/Integration/PrivacyManagerReadsMessagesTest`.
