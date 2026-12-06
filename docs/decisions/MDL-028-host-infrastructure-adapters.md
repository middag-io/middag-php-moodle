---
title: 'Host infrastructure adapters: HTTP guard, MUC cache, mail transport, translator, privacy provider, error log, persistence'
status: accepted
date: 2026-12-04
last-updated: 2026-12-06
lang: en
domains: [moodle, infrastructure, http, cache, mail, translation, privacy, logging, persistence]
deciders: [leadership]
decision: 'Moodle supplies only the host piece behind each Symfony contract that FW-023 names (a destination guard for GuardedHttpClient, MoodleMucAdapter, MoodleMailTransport, MoodleTranslator), delegates privacy to tagged providers and lets their failures propagate, logs server errors once through Symfony ErrorListener with a PSR-3 logger that is never MoodleLogger, and keeps persistence on the Moodle DML with no after-commit hook and no DBAL.'
related: [middag-php-framework:FW-023, middag-php-framework:FW-010, middag-php-framework:FW-013, middag-php-framework:FW-017, middag-php-framework:FW-022, middag-php-framework:FW-024, MDL-009, MDL-026, MDL-027]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-028: Host infrastructure adapters: HTTP guard, MUC cache, mail transport, translator, privacy provider, error log, persistence

## Context

FW-023 moves password hashing, mail, HTTP, cache and translation onto the contracts of the Symfony components and leaves each host one thing to supply: a mail transport, a destination guard, a cache adapter, a translator. FW-010 makes Symfony's `ErrorListener` the one place that logs a failed request. FW-013 and FW-017 fix the persistence seam. This record says what Moodle supplies, with the Moodle behaviour that decides each rule.

Moodle facts that shape the adapters:

- **Outbound HTTP has a security helper, not an HTTP client.** `\core\files\curl_security_helper::url_is_blocked()` checks a URL against the site's blocked hosts, allowed ports and address ranges, and `get_resolve_info()` returns the addresses it resolved in `CURLOPT_RESOLVE` form (`lib/classes/files/curl_security_helper.php` `:86`, `:342` on 4.5 and 5.3). Moodle's own `curl` class also asks every plugin that defines `<component>_curl_security_helper()` (`lib/filelib.php` 4.5 `:3750-3783`, 5.3 `:3743-3778`) and sends a URL without the proxy when `is_proxybypass()` matches (`lib/moodlelib.php` 4.5 `:9667`, 5.3 `:9563`; `filelib.php` 4.5 `:3507`, 5.3 `:3496`).
- **MUC areas are declared by plugins and have their own expiry.** An area is a `db/caches.php` definition read by `cache::make($component, $area)`; its `ttl` and its store are the site's choice (`cache/classes/definition.php` `:244`, `:665`; `cache/classes/ttl_wrapper.php:20-29`). The cache API has no per-item TTL.
- **`email_to_user()` takes user objects and sends one message.** It has no Cc or Bcc, one attachment, and an attachment path it tests against a list of directories (`lib/moodlelib.php` 4.5 `:5618`, `:5875-5919`; 5.3 `:5519`, `:5814-5862`).
- **`get_string()` has no language argument.** Its fourth parameter is `$lazyload`; the language is `current_language()`. The string manager's `get_string($identifier, $component, $a, $lang)` takes one, and `string_exists()` always looks in the current language (`lib/moodlelib.php` 4.5 `:6987`, 5.3 `:6933`; `lib/classes/string_manager_standard.php` `:278-281`, `:294`). A missing string returns `[[id]]` (`:358`).
- **The privacy manager catches every throwable of a component** and passes it to an observer that marks the component as failed (`privacy/classes/manager.php:609-640`, same on both lines).
- **`debugging()` prints.** `MoodleLogger` calls it, so a record written during a response is echoed into the page when debugging is displayed (`lib/weblib.php` 4.5 `:2461`, 5.3 `:2533`).
- **The DML owns the connection.** Delegated transactions, the table prefix, query counting and the read replica live in `moodle_database`, and the driver handle is a protected property (`lib/dml/moodle_database.php` 4.5 `:182`, `:432`, `:2700`, `:2724`; 5.3 `:182`, `:432`, `:2690`, `:2714`; `mysqli_native_moodle_database.php:51`, `pgsql_native_moodle_database.php` 4.5 `:62`, 5.3 `:62`).

## Decision

### HTTP client

1. The Moodle HTTP client is `GuardedHttpClient` (FW-023) built with a Moodle `DestinationGuardInterface`. There is no Guzzle-shaped surface and no class that wraps the client. Domain code type-hints `HttpClientInterface` or the PSR-18 `ClientInterface`.
2. The guard is `Middag\Moodle\Http\Client\MoodleDestinationGuard` (`final`, `@internal`, bound automatically by `MoodleBootstrap::configure()`). On every hop `pin($host, $url)` asks `curl_security_helper::url_is_blocked()` for the URL, then every `<component>_curl_security_helper()` helper that plugins define. A blocked URL throws `MoodleTransportException`.
3. With no proxy in play, `pin()` returns the first address of `get_resolve_info()` for the host. `GuardedHttpClient` puts it in the `resolve` option, so the connection goes to the address that was checked and DNS is not asked again (FW-023: DNS rebinding).
4. **Proxy.** The guard builds the proxy URL from `$CFG->proxyhost`, `proxyport`, `proxyuser` and `proxypassword` (user and password URL-encoded): `http://` for an HTTP proxy and `socks5h://` for `proxytype` `SOCKS5`, so with either type the proxy resolves the destination name and no local DNS answer is used unpinned. With credentials, `CURLOPT_PROXYAUTH` offers Basic and NTLM through `extra.curl`, as Moodle's own `curl` class does; a transport other than curl sends Basic only. `$CFG->proxybypass` becomes the client's `no_proxy` with the transport's rule: an entry matches the host itself or any subdomain (`corp.example` also bypasses `evil.corp.example`, and `*.corp.example` also covers `corp.example`), `*` matches every host, and a subnet entry is dropped, so such a URL goes through the proxy. This differs from Moodle's `is_proxybypass()`, which is not consulted. The proxy variables of the environment are ignored. For a URL outside the bypass list while a proxy is set, `pin()` validates the URL only, and `assertConnected()` accepts the proxy's own address and refuses any other. Guard and client take the proxy settings from the same `clientOptions()`; where they disagree about whether a URL is proxied, the request is refused.
5. `assertConnected($ip, $url)` runs on every `primary_ip` that `on_progress` reports. Without a proxy it accepts only the address `pin()` returned for that hop.
6. **Time.** `max_duration` bounds the whole call, redirect hops included: the hops of one call share one budget.
7. `MoodleTransportException` (`@api`) implements `Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface`, so a refused destination and a transport failure are caught as one type. It belongs to the HTTP client only: a queue failure throws Messenger's own `TransportException` (MDL-027). A status of 400 or above throws `ClientException` or `ServerException` when the content or status is read, unless the caller passes `getContent(false)`. No Moodle code returns `null` or a decoded error body.
8. PSR-18 is derived with `HttpClientFactory::createPsr18()`, which returns Symfony's `Psr18Client`. The Moodle composition adds nothing to it.
9. The Moodle repository runs `HttpClientDecoratorConformanceTestCase` (FW-024) against the Moodle client, with the `proxyActive` capability on.

### Cache: `MoodleMucAdapter`

10. `Middag\Moodle\Cache\MoodleMucAdapter` (`final`, `@api`) extends `Symfony\Component\Cache\Adapter\AbstractAdapter` and implements `doFetch`, `doHave`, `doDelete`, `doClear` and `doSave(array $values, int $lifetime)`. The cache service `cache.app` is bound to it by the consumer's composition root, as the cache area binding (MDL-026): `MoodleBootstrap::configure()` binds no cache adapter, because the adapter needs the consumer's component and area. There is no hand-written PSR-16 class.
11. The constructor takes the Moodle `component` and the MUC `area`. An empty `component` or `area` throws `MoodleConfigurationException`; the adapter never falls back to memory. A `db/caches.php` definition for the area is the plugin's: a library cannot declare one. The adapter refuses an area that does not exist in the site's cache configuration when it is first used, with the same exception.
12. **TTL is per item.** `doSave` receives `$lifetime`; the adapter stores the expiry next to the value and discards the entry in `doFetch` and `doHave` once it has passed. A lifetime of zero means no expiry. The adapter does not use the definition's `ttl`.
13. Symfony ids are hashed into MUC keys made of `[a-f0-9]`, so the area works with `simpleKeys` on or off.
14. `clear()` on an adapter with an empty namespace purges the area (`cache::purge()`, `cache.php:1201`). With a namespace it uses `enableVersioning()` (FW-023), because other namespaces may share the area and a purge would clear them.
15. `MoodleMucAdapter` runs `CacheAdapterConformanceTestCase`, including the `createMisconfigured()` clause for the missing area.

### Mail: `MoodleMailTransport`

16. `Middag\Moodle\Mail\MoodleMailTransport` (`final`, `@api`, bound automatically by `MoodleBootstrap::configure()`) extends `AbstractHostTransport` (FW-023) and implements `acceptedRecipients()` and `deliver()`. The framework's checks run first: the message must be an `Email`, every envelope recipient must be accepted, and no subject or header value contains CR or LF.
17. `acceptedRecipients()` returns the To addresses only. A Cc, a Bcc or any envelope-only recipient throws `TransportException` naming the address, before anything is sent.
18. `deliver()` throws `TransportException` for each of these, before anything is sent:
    - more than one attachment (`email_to_user()` has one `$attachment`);
    - an attachment that is not backed by a file, whose path contains `..`, or that is outside `$CFG->dataroot` and `$CFG->tempdir`;
    - an inline part referenced as `cid:` (`email_to_user()` cannot embed);
    - more than one From address or more than one Reply-To address (it takes one of each).
19. Each To recipient gets its own `email_to_user()` call, with a pseudo-user cloned from the no-reply user so any address works without an account. When `email_to_user()` returns `false`, the transport throws `TransportException` naming the recipient and the number already delivered, and sends no further message.
20. Moodle's own attachment list also allows `$CFG->dirroot`, `$CFG->cachedir`, `$CFG->localcachedir` and `$CFG->localrequestdir` (`moodlelib.php` 4.5 `:5887-5912`); the transport narrows it to the data and temp directories because the code directory holds `config.php`. Moodle silently replaces an attachment whose path contains `..` with an error attachment (`:5876-5880`); the transport refuses it instead.
21. Mail events (`MessageEvent`, `SentMessageEvent`, `FailedMessageEvent`) come from `AbstractTransport::send()` and need no Moodle code. `MoodleMailTransport` runs `MailTransportConformanceTestCase`.

### Translator: `MoodleTranslator`

22. `Middag\Moodle\Translation\MoodleTranslator` (`final readonly`, `@api`, bound automatically by `MoodleBootstrap::configure()`) implements `Symfony\Contracts\Translation\TranslatorInterface` and the framework's `TranslationProbeInterface`. The Symfony `domain` is the Moodle component. A null domain, `messages` and `validators` mean the plugin's own component (`HostComponentContextInterface`); any other domain is used as the component name.
23. `trans($id, $parameters, $domain, $locale)` first asks `has()`. When the host catalogue holds the id:
    - with a `$locale`, it calls `get_string_manager()->get_string($id, $component, $a, $locale)`;
    - with no `$locale`, it calls `get_string($id, $component, $a)`. The function's fourth parameter is `$lazyload`, so a locale is never passed to it.
24. When the id is not in the catalogue, `trans()` formats the id with `TranslatorTrait` (pipe plural by `%count%`, literal placeholders) and does not call `get_string()`. The Validator passes message templates as ids; a string manager call with such an id is an invalid identifier and prints a debugging notice (`string_manager_standard.php:355`).
25. **Parameters.** A Symfony `%name%` and a Validator `{{ name }}` become the property `name` of the `$a` object, with the delimiters removed. With no parameters `$a` is `null`.
26. `has($id, $domain, $locale)` is `isset(get_string_manager()->load_component_strings($component, $locale ?? current_language())[$id])`. It does not call `string_exists()`, which always looks in the current language, and it never treats the `[[id]]` echo as present.
27. `getLocale()` returns `current_language()`.
28. `MoodleBootstrap::configure()` binds `ViolationKeyMap` and the translator to the Validator, so a violation reaches the wire as a short dotted key in the `validators` domain and Moodle resolves it as a string id of the plugin's component.
29. `TranslatorBagInterface` is evaluated and not implemented: its `getCatalogue()` must return a `MessageCatalogueInterface`, and the host catalogue is not enumerable across components at a reasonable cost (FW-023). The standalone probe delegates to the bag; Moodle's probe is item 26.
30. `MoodleTranslator` runs `TranslatorConformanceTestCase`.

### Privacy provider

31. `PrivacyProvider` collects the plugin's privacy providers from `tagged_iterator('privacy.provider')` through the `@internal` service `middag.privacy_providers`, tagged `middag.host_entry` (FW-022). A failure of the repository or of any provider is logged and rethrown, not swallowed. MDL-009 holds the rules and the tests; this record only states that the privacy provider belongs to the same adapter set.

### Error log

32. The kernel binds Symfony's `ErrorListener` (`controller: null`, FW-010) to `FailSafeLogger(RedactingLogger(inner))`. The `inner` logger is the PSR-3 logger the container binds, chosen by the rule of the kernel's `errorLogger()`: the container's logger unless it is `MoodleLogger`, otherwise `ErrorLogLogger`. `MoodleLogger` is never used for this record because it calls `debugging()`, which echoes the message and its trace into the page before the error response is sent. `HostCallback` (MDL-026) writes its `critical` line for a failed boot through `ErrorLogLogger`, because no container exists then, and the library version notice writes through the container's logger, never through `MoodleLogger`.
33. `ErrorListener` writes the one log line of a failure. `MoodleExceptionRenderer` writes no log line: it carries only the rendering and the 401, 403 and refusal answers.
34. The level is Symfony's order (FW-010): a `middag.exceptions_mapping` entry, then the nearest `#[WithLogLevel]` on the class or a parent, then `critical` for a failure without a status or with status 500 or more, `error` below that. The Moodle composition adds `required_capability_exception` (status 403) and `require_login_exception` (status 401) to the mapping, both at `notice`.
35. `ErrorLogLogger` writes the `exception` context entry as the class, message, file and line, and a trace in `getTraceAsString()` layout **without argument values**, because a frame's arguments can carry credentials or tokens when `zend.exception_ignore_args` is off. No other part of the record carries an argument.
36. A failing logger never changes the response (`FailSafeLogger`).

### Persistence

37. **After-commit is not supported.** Moodle's delegated transaction gives a plugin no commit hook (`moodle_database.php` 4.5 `:2700-2776`, 5.3 `:2690-2766`; `moodle_transaction::allow_commit()` and `rollback()`, `lib/dml/moodle_transaction.php:88`, `:101`), and the connection seam cannot promise one on every host (FW-013). Laravel's `ShouldDispatchAfterCommit` and a listener's `$afterCommit` have no Moodle counterpart. A side effect that must follow a commit is dispatched by the caller after the outer `transaction()` call returns.
38. `MoodleConnectionAdapter`, `MoodleSqlDialect`, `TransactionManager` and `SqlGenerator` follow the mutable `QueryBuilder` of FW-013 (every fluent method changes the receiver, `clone()` branches it) and never change Moodle's DML behaviour: queries run through `$DB`, transactions through `start_delegated_transaction()`, tables carry Moodle's prefix.
39. **Doctrine DBAL is not the connection.** Moodle's driver handle is a protected property, so DBAL could only reach it by reflection. Using it would bypass the delegated transactions Moodle tracks in PHP, the `{table}` prefix, query counting and logging, and the read replica, and DBAL's `mysqli` and `pgsql` drivers cannot reuse the `sqlsrv` and `oci` drivers Moodle also ships (FW-013). DBAL stays what FW-017 makes it: an optional standalone schema builder.
40. **`execute()` returns the affected rows.** The framework's `ConnectionInterface::execute()` always returns the affected-row count (0 for no match and for DDL). `MoodleConnectionAdapter::execute()` classifies the statement by its first keyword, after leading whitespace and `--` or `/* */` comments: only `INSERT`, `UPDATE`, `DELETE` and `WITH` are counted; anything else, `MERGE` and `REPLACE` included, goes through `$DB->execute()` and returns 0. Every failure, counted or not, DDL included, throws `MiddagPersistenceException` with Moodle's exception as `previous`: `dml_exception` (a duplicate key is a `dml_write_exception` on mysqli and sqlsrv and a `dml_read_exception` on postgres, where the count is a read), `ddl_exception`, or the `coding_exception` Moodle's `execute()` throws for a `;`. A counted statement runs in the open delegated transaction, or in a new one that commits on success and rolls back (rethrowing the same `Throwable`) on failure. The count depends on `$DB->get_dbfamily()`:
    - `postgres`: `get_field_sql("WITH middag_affected AS (<sql>\n RETURNING 1) SELECT COUNT(*) FROM middag_affected")`, after a trailing `;` and whitespace are trimmed; `RETURNING` starts a new line, so a trailing `--` comment cannot swallow it. A statement that already starts with `WITH`, or has a `RETURNING` outside parentheses, literals (single-quoted strings, `E'...'` strings with backslash escapes, double-quoted identifiers and `$tag$` dollar quotes, read left to right in one pass, so a quote inside another literal cannot hide a `RETURNING`) and comments, is refused with `MiddagPersistenceException` before it runs. A table with a `DO INSTEAD` or `DO ALSO` rule is not supported: postgres refuses such a table in a data-modifying CTE.
    - `mysql` (`mysqli`, `mariadb`, `auroramysql`): `$DB->execute()`, then `SELECT ROW_COUNT()`; a negative value (a `WITH ... SELECT`) reads as 0.
    - `mssql` (`sqlsrv`): `$DB->execute()`, then `SELECT @@ROWCOUNT AS n`.
    - any other family (`oracle`, which Moodle 4.5 still ships): a counted statement throws `MiddagPersistenceException` "unsupported database family"; an uncounted one still runs.
41. **Found rows on the mysql family.** Moodle's mysqli driver builds its `real_connect()` flags from `dboptions` `clientcompress` and `ssl` only (`lib/dml/mysqli_native_moodle_database.php:554-573` on 4.5, `public/lib/dml/mysqli_native_moodle_database.php:554-573` on 5.3); it never sets `MYSQLI_CLIENT_FOUND_ROWS`, and no dboption or `extrainfo` reaches that flag. `ROW_COUNT()` therefore counts **changed** rows: an `UPDATE` that writes the values a row already holds counts 0 (measured on MySQL 8.4 with Moodle 4.5 and 5.3). This is the host limit the framework contract allows ("unless the connection enables found rows"); the adapter does not fail closed on it. If a future Moodle set the flag in that `real_connect()` call, the same `UPDATE` would count 1, as on postgres and sqlsrv, and the integration test accepts both counts on the mysql family. A guarded claim (`UPDATE ... WHERE ... IS NULL`) is unaffected: it always changes the row it matches.
42. **Moodle's query log guard.** On `mysql` and `mssql` the count is read by a second query, and Moodle's query log (`dboptions` `logall`, `logslow`; `moodle_database::query_log()`) inserts into `log_queries` between the two, which replaces the count. Moodle logs by the connection's own `dboptions`, so the adapter reads them in its constructor from `$DB->export_dbconfig()` (a constructor argument overrides them in tests). With `logall` a counted statement is refused before it runs. With `logslow` the adapter times `$DB->execute()` and refuses the count when the time, plus Moodle's own 0.00001 s margin, reaches the limit, that is whenever Moodle could have logged it; the statement is rolled back when the adapter opened the transaction. Inside the caller's transaction the refusal comes after the statement ran, so the write stays in that transaction: the caller that catches the exception must roll back, or treat the count as unknown. `postgres` reads the count in the same statement and is not guarded.
43. **Read replica on postgres.** The postgres count is a `get_field_sql()`. It runs inside a delegated transaction, so with a read replica configured (`dboptions` `readonly`) the write itself still reaches the primary. But Moodle sees a read, not a write, and does not mark the table as written for the request; after the commit, a later read of that table in the same request can go to a replica that has not caught up and miss the write. List the tables a counted statement writes, claim tables in particular, in `readonly['exclude_tables']` so their reads stay on the primary.
44. **T-SQL on mssql.** `MoodleSqlDialect` writes T-SQL for the three clauses the contract appends at the end of a statement, and `MoodleConnectionAdapter` finishes the statement on mssql before it runs, because none of them is valid T-SQL in that place:
    - Pagination: `OFFSET n ROWS FETCH NEXT m ROWS ONLY` (a limit with no offset starts at row 0; an offset with no limit has no FETCH). OFFSET needs an ORDER BY, and the dialect cannot see the query, so the adapter adds `ORDER BY (SELECT NULL)` when the statement has no top-level ORDER BY (one inside a subquery, a literal, a comment or a `[bracketed]` name, or after a dot, does not count), as Moodle's own sqlsrv paging adds `ORDER BY 1` (`sqlsrv_native_moodle_database::get_recordset_sql()`). SQL Server refuses `ORDER BY (SELECT NULL)` after a top-level `DISTINCT` (Msg 145) and on a `UNION`, `EXCEPT` or `INTERSECT` (Msg 104), so there the adapter adds `ORDER BY 1`. Only the top-level page is completed: a paginated subquery, derived table or UNION member (QueryBuilder wraps a member with its own limit in a derived table) must carry its own ORDER BY, and one that does not is refused with `MiddagPersistenceException` instead of failing with Msg 153. The order is then unspecified, as it is without a limit; a caller that needs a stable page orders it. `FETCH NEXT 0 ROWS`, which SQL Server refuses, reads nothing without a query.
    - Row lock: the table hints `WITH (UPDLOCK, ROWLOCK)` for `update` and `WITH (HOLDLOCK, ROWLOCK)` for `share`. The adapter takes the hint from the end of the statement (or from just before the pagination) and puts it after every source of the top-level FROM, after its alias: the first table, each JOIN and each comma-separated table. A table hint applies to the table it follows, so every table of the join is locked, as `FOR UPDATE` locks the matching rows of every table on postgres and mysql. The supported shape is a single SELECT whose top-level sources are all `{table}`s; anything else is refused with `MiddagPersistenceException` instead of running with a partial lock or none: a derived table or a CTE name as a top-level source, a table written without braces, a quoted or bracketed alias, a source that already carries a table hint, `APPLY`, `UNION`/`EXCEPT`/`INTERSECT`, or no top-level FROM. Sources are found with or without whitespace around the comma or after JOIN. The FROM list ends at the first clause keyword (WHERE, GROUP BY, HAVING, ORDER BY, OFFSET) that is not a name: one after a dot (`b.offset`), inside a longer word or inside a `[bracketed]` name does not end it; and if a FROM, JOIN or `, {table}` still follows the end the adapter found, the read is refused rather than locked in part. Subqueries and CTEs outside the top-level FROM (in a WHERE, for example) are not locked, as with `FOR UPDATE` on postgres and mysql. A hint written by hand elsewhere in the statement is not the dialect's and runs as written.
    - Upsert: the dialect writes the same ` ON CONFLICT (keys) DO UPDATE SET col = excluded.col` (or `DO NOTHING`) text as on postgres, and the adapter runs that `INSERT ... VALUES ... ON CONFLICT` as `MERGE INTO {table} WITH (HOLDLOCK) ... USING (VALUES ...)`, with `WHEN MATCHED THEN UPDATE` for the update columns and `WHEN NOT MATCHED THEN INSERT`. A MERGE must end with `;`, which Moodle's `execute()` refuses, so the MERGE runs through `get_field_sql()` in one batch with `SET NOCOUNT ON` and selects `@@ROWCOUNT` (rows inserted or updated) as the count. The MERGE runs in `BEGIN TRY ... END TRY BEGIN CATCH ... THROW; END CATCH`: on any error, a conversion error or an abort under `XACT_ABORT` included, NOCOUNT is put back as it was and the error reaches the caller as `MiddagPersistenceException`, never as a count. An error that aborts the batch before TRY runs (a missing table, found at execution by deferred name resolution) skips the CATCH, so the adapter also reads NOCOUNT before the batch and, when the batch fails and NOCOUNT was off, sets it off again, best effort, before it rethrows the original error. On success NOCOUNT is put back before the SELECT. With `DO NOTHING` and several rows, the source keeps the first row of each key in VALUES order (`ROW_NUMBER()` over the keys), so a later duplicate is skipped as on postgres instead of failing on the key. A row with a NULL key is always kept, since NULLs never conflict on postgres or in the MERGE. With `DO UPDATE`, two rows with the same key fail, as they do on postgres. Like every count, the MERGE runs inside a delegated transaction. The rewrite fires on any `INSERT INTO {table} (...) VALUES ... ON CONFLICT (...) DO NOTHING|DO UPDATE SET col = excluded.col, ...` on mssql, hand-written or not: `ON CONFLICT` is not T-SQL, so the rewrite only changes statements SQL Server would refuse.
    - So `supports(Capability::RowLock)` and `supports(Capability::Upsert)` are true on mssql, and the framework's connection kit runs every dialect case on sqlsrv.
45. **Nested transactions have no savepoint.** `TransactionManagerInterface` leaves the nested boundary host-defined; on Moodle, a boundary opened inside an open one is a nested delegated transaction. Its rollback undoes nothing on its own: `rollback_delegated_transaction()` marks the whole transaction for rollback and rethrows the same Throwable (`moodle_database::rollback_delegated_transaction()`). The enclosing transaction is doomed: its later `allow_commit()` throws `dml_transaction_exception` ("Tried to commit transaction after lower level rollback"), even when the caller caught the inner failure and the outer operation returned, and nothing written in either boundary is kept. `executeGraceful()` nested inside an open boundary rethrows like `executeAtomic()`; it returns the Throwable only at the outermost boundary, once Moodle's transaction is unwound. The outermost boundary leaves no transaction open and does nothing to a transaction it did not open: after a failure it calls `moodle_database::force_transaction_rollback()` when Moodle left the transaction open (a doomed commit, or an inner delegated transaction the operation started and never closed, which `moodle_database::commit_delegated_transaction()` refuses as an invalid commit), and a boundary inside a caller's own transaction only rethrows. A doomed outermost `executeGraceful()` therefore returns the commit's `dml_transaction_exception`, not the inner failure. The adapter adds no savepoint. An operation given to either boundary must not return a Throwable: the boundary commits and returns it, and the caller reads a committed write as a failure.

## Symfony reference

Versions: `symfony/http-client`, `symfony/cache`, `symfony/http-kernel` and `symfony/dependency-injection` 7.4: v7.4.25, 8.1: v8.1.13; `symfony/translation-contracts`, `symfony/http-client-contracts` and `symfony/cache-contracts` 3.8.1 on both lines; `symfony/mailer` and `symfony/translation` v7.4.24 and v8.1.12.

| Behaviour used | Package path | 7.4 | 8.1 |
|---|---|---|---|
| `NoPrivateNetworkHttpClient`: the check and `resolve` pin of the first hop | http-client `NoPrivateNetworkHttpClient.php` | :89-109, `dnsResolve` :229-236 | :84-124 (first hop :105-110), `dnsResolve` :146-178 |
| `primary_ip` checked from `on_progress` | same | :115-120 | :112-118 |
| Redirect loop: inline in the class on 7.4, in an `@internal` trait on 8.1 | same; http-client `Internal/FollowRedirectsTrait.php` | :126-195, method rule :164 | trait :34-123, method rule :90, call :124 |
| `HttpClientInterface::request()`, options `resolve`, `proxy`, `no_proxy`, `max_duration` | http-client-contracts `HttpClientInterface.php` | :66, :68, :70, :75, :113 | :66, :68, :70, :75, :113 |
| `TransportExceptionInterface`; the client's `TransportException` | http-client-contracts `Exception/TransportExceptionInterface.php`; http-client `Exception/TransportException.php` | :19; :19 | :19; :19 |
| 4xx and 5xx throw at `getContent()` | http-client `Response/CommonResponseTrait.php` | :41, :181-185 | :41, :181-185 |
| `Psr18Client` | http-client `Psr18Client.php` | :51, :92 | :51, :92 |
| `AbstractTransport::send()` dispatches the message, failure and sent events | mailer `Transport/AbstractTransport.php` | :61, :75, :92, :98 | :61, :75, :92, :98 |
| Envelope recipients, including those taken from the headers | mailer `Envelope.php`; `DelayedEnvelope.php` | :36-41; :60-69 | :36-41; :60-69 |
| `MessageCatalogue::has()` | translation `MessageCatalogue.php` | :86 | :86 |
| `AbstractAdapter`, protected constructor | cache `Adapter/AbstractAdapter.php` | :27, :39 | :27, :39 |
| `doFetch`, `doHave`, `doClear`, `doDelete`, `doSave`; `@internal` trait; `enableVersioning()` | cache `Traits/AbstractAdapterTrait.php` | :24, :56-87, :276 | :24, :56-87, :276 |
| `Psr16Cache`, `ProxyAdapter` | cache `Psr16Cache.php`, `Adapter/ProxyAdapter.php` | :28; :27 | :28; :27 |
| `TranslatorInterface::trans()`, `getLocale()` | translation-contracts `TranslatorInterface.php` | :64, :69 | :64, :69 |
| `TranslatorTrait::trans()` | translation-contracts `TranslatorTrait.php` | :21, :38 | :21, :38 |
| `ErrorListener`: constructor, `logKernelException()`, the log call with the exception in context | http-kernel `EventListener/ErrorListener.php` | :39, :48, :74, :171-177 | :39, :48, :74, :165-171 |
| Level order: mapping, `#[WithLogLevel]`, then `critical` or `error` | same | :183-201 | :177-195 |
| `#[WithLogLevel]` | http-kernel `Attribute/WithLogLevel.php` | :22-27 | :22-27 |
| `tagged_iterator()`, `TaggedIteratorArgument`, `RewindableGenerator` | dependency-injection `Loader/Configurator/ContainerConfigurator.php`, `Argument/TaggedIteratorArgument.php`, `Argument/RewindableGenerator.php` | :147; :19; :17 | :152; :19; :17 |

Moodle host facts, 4.5 and 5.3 (paths under the Moodle root; on 5.3 under `public/`):

| Fact | File | 4.5 | 5.3 |
|---|---|---|---|
| `url_is_blocked()`, `get_resolve_info()` | `lib/classes/files/curl_security_helper.php` | :86, :342 | :86, :342 |
| Plugin security helpers and resolve info used by `curl` | `lib/filelib.php` `check_securityhelper_blocklist()` | :3750-3783 | :3743-3778 |
| Proxy settings the guard reproduces (the functions themselves are not called) | `lib/filelib.php` `get_moodle_proxy_url()`; `lib/moodlelib.php` `is_proxybypass()` (its match rule is not reproduced, see item 4) | :3087; :9667 | :3049; :9563 |
| MUC definition `ttl`, `simplekeys`; `purge()`; key hashing | `cache/classes/definition.php`; `cache/classes/cache.php`; `cache/classes/helper.php` | :244, :665, :151; :1201; :636 | same lines |
| `email_to_user()`, null-user refusal, attachment handling | `lib/moodlelib.php` | :5618, :5624, :5875-5919 | :5519, :5563, :5814-5862 |
| `get_string()`, `get_string_manager()`, `current_language()` | `lib/moodlelib.php` | :6987, :6858, :6737 | :6933, :6804, :6683 |
| String manager `get_string()`, `string_exists()`, `load_component_strings()`, missing string | `lib/classes/string_manager_standard.php` | :294, :278-281, :112, :355-358 | same lines |
| Privacy component callbacks and failure observer | `privacy/classes/manager.php` | :575-640 | :575-640 |
| `debugging()` | `lib/weblib.php` | :2461 | :2533 |
| Delegated transactions, prefix, query log | `lib/dml/moodle_database.php` | :182, :432, :2700-2776 | :182, :432, :2690-2766 |
| Driver handle is protected | `lib/dml/mysqli_native_moodle_database.php`; `lib/dml/pgsql_native_moodle_database.php` | :51; :62 | :51; :62 |
| Read replica | `lib/dml/moodle_read_slave_trait.php`; `lib/dml/moodle_read_replica_trait.php` | :84 | :81 |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| The MUC area can expire entries before the item TTL. | The area's own `ttl` and the store behind it are the site's configuration (`definition.php:665`, `ttl_wrapper.php:20-29`). The adapter stores its own expiry and honours it, but cannot keep an entry the area has dropped. This is the adapter's one documented exception (FW-023). |
| The mail transport narrows Moodle's attachment directories to data and temp. | `email_to_user()` also accepts `$CFG->dirroot`, where `config.php` lives (`moodlelib.php:5887-5912`). A refusal is safer than the host default. |
| `MoodleTranslator` formats an unknown id itself instead of asking Moodle. | Moodle echoes `[[id]]` and prints a debugging notice for an identifier it does not know (`string_manager_standard.php:355-358`); the Validator's templates are not identifiers. |
| `TranslatorBagInterface` is not implemented. | The host catalogue is not enumerable across components at a reasonable cost (FW-023). |
| With a proxy, DNS pinning has no effect. | The proxy resolves the host (`http://`, or `socks5h://` for SOCKS5; never `socks5://`, where curl would resolve locally without a pin). `pin()` validates the URL and `assertConnected()` accepts the proxy address only; the proxy must block private destinations itself for what a URL check cannot see (FW-023). `proxybypass` follows the transport's `no_proxy` rule, wider than `is_proxybypass()` for suffixes, and a subnet entry is not honoured. |
| No after-commit dispatch. | Moodle's delegated transaction offers no commit hook (FW-013). |
| `execute()` counts changed rows, not matched rows, on the mysql family. | Moodle's mysqli connection never sets `MYSQLI_CLIENT_FOUND_ROWS` and offers no option for it (item 41); the framework contract allows it. |
| A counted statement is refused with `logall`, and with a `logslow` the statement reaches, on mysql and sqlsrv. | The query log would write between the statement and its count (item 42). |
| A counted statement throws on the oracle family. | Moodle's oci driver has no counting path this adapter implements (item 40). |
| On mssql a paginated query with no ORDER BY gets `ORDER BY (SELECT NULL)`, and a row lock is refused unless every top-level source is a `{table}` in a single SELECT. | OFFSET needs an ORDER BY, and a table hint must follow each table it locks; the dialect cannot see the query (item 44). |
| No DBAL connection. | The driver handle is reachable only by reflection and would bypass the DML (FW-013, FW-017). |
| `MoodleDestinationGuard` is `@internal` and has no public name beyond the composition. | The guard is a binding of `GuardedHttpClient`; a product that needs a different policy writes its own `DestinationGuardInterface` and its own binding. |

## Tests that prove it

All tests live under `tests/` of `middag-io/moodle`. The kit classes are the ones FW-023 and FW-024 ship in `Middag\Framework\...\Conformance` namespaces.

| Clause | Test | State |
|---|---|---|
| Items 1 and 8: the client is `GuardedHttpClient`, `createPsr18()` returns `Psr18Client`, and no other client class exists | tests/Http/Client/MoodleHttpClientBindingTest | coded |
| Item 2: a URL blocked by `curl_security_helper` or by a plugin helper is refused on every hop with `MoodleTransportException` | tests/Http/Client/MoodleDestinationGuardTest | coded |
| Item 3: the checked address is pinned through `resolve` on the first request and on each redirect hop | tests/Http/Client/MoodleDestinationGuardPinTest | coded |
| Items 4 and 5: proxy configured and host outside `proxybypass`, the guard validates the URL and accepts the proxy address only; a guard and client that disagree refuse the request; `assertConnected()` runs on every reported `primary_ip` | tests/Http/Client/MoodleDestinationGuardProxyTest | coded |
| Item 6: hops of one call share one `max_duration` | tests/Http/Client/MoodleHttpClientTotalDurationTest | coded |
| Item 7: `MoodleTransportException` is a `TransportExceptionInterface`; 4xx and 5xx throw at `getContent()`; no `null` return | tests/Http/Client/MoodleHttpClientFailureRulesTest | coded |
| Item 9: destination guard conformance, `proxyActive` on. The kit runs with a stand-in helper: against Moodle's real `curl_security_helper` (kit host names resolvable on the runner) every case passed but the DNS rebinding one, because the guard pins the address the real helper resolved itself and the kit's resolve seam cannot answer differently; the real helper's refusals are proved in a real site by tests/Integration/Security/OutboundRequestRefusalTest | tests/Conformance/MoodleHttpClientDecoratorTest (extends `HttpClientDecoratorConformanceTestCase`) | coded |
| Items 10 and 11: the adapter is an `AbstractAdapter`, takes component and area, throws without them and for a missing area, and never falls back to memory | tests/Cache/MoodleMucAdapterConstructionTest | coded |
| Item 10: `configure()` binds no cache adapter and the consumer root defines `cache.app` with component and area | tests/Runtime/CacheAreaBindingTest (MDL-026) | coded |
| Items 16, 22 and 28: `configure()` binds the mail transport, the translator and `ViolationKeyMap` | tests/Runtime/MoodleBootstrapRegisterTest (`bindsTheGuardMailTransportTranslatorAndViolationKeyMap`, MDL-026) | coded |
| Item 2: `configure()` binds the destination guard | tests/Runtime/MoodleBootstrapRegisterTest (`bindsEveryPort`, `bindsTheGuardMailTransportTranslatorAndViolationKeyMap`) | coded |
| Item 12: per-item TTL, an expired entry is gone from `doFetch` and `doHave` | tests/Cache/MoodleMucAdapterTtlTest | coded |
| Item 13: ids with any character map to valid MUC keys on a `simpleKeys` area | tests/Cache/MoodleMucAdapterKeysTest | coded |
| Item 14: an empty namespace purges the area, a namespace uses versioning and leaves another namespace intact | tests/Cache/MoodleMucAdapterClearTest | coded |
| Item 15: cache adapter conformance | tests/Conformance/MoodleCacheAdapterTest (extends `CacheAdapterConformanceTestCase`) | coded |
| Items 16 and 17: only an `Email` is sent, a Cc, a Bcc or an envelope-only recipient is refused with the address named, nothing is sent | tests/Mail/MoodleMailTransportRecipientsTest | coded |
| Item 18: more than one attachment, a non-file, `..`, a path outside data and temp, a `cid:` part, two From and two Reply-To are refused before sending | tests/Mail/MoodleMailTransportRefusalsTest | coded |
| Item 19: one `email_to_user()` call per To recipient; a `false` result throws naming the recipient and the count already delivered | tests/Mail/MoodleMailTransportDeliveryTest | coded |
| Item 20: an attachment under `$CFG->dirroot` is refused; `..` is refused, not replaced | tests/Mail/MoodleMailTransportAttachmentPathsTest | coded |
| Item 21: mail transport conformance | tests/Conformance/MoodleMailTransportTest (extends `MailTransportConformanceTestCase`) | coded |
| Items 22 and 23: domain to component mapping; a known id with a locale goes to the string manager with the locale; with no locale it goes to `get_string()` | tests/Translation/MoodleTranslatorTransTest | coded |
| Item 24: an unknown id is formatted by `TranslatorTrait` (plural by `%count%`, placeholders) and `get_string()` is not called | tests/Translation/MoodleTranslatorUnknownIdTest | coded |
| Item 25: `%name%` and `{{ name }}` become `$a->name`; no parameters give `null` | tests/Translation/MoodleTranslatorParametersTest | coded |
| Items 26 and 27: `has()` uses the passed locale or the current language and rejects the `[[id]]` echo; `getLocale()` | tests/Translation/MoodleTranslatorProbeTest | coded |
| Item 28: the Validator uses the bound translator and `ViolationKeyMap` keys resolve as string ids of the plugin | tests/Translation/MoodleViolationKeyBindingTest | coded |
| Item 29: the translator does not implement `TranslatorBagInterface` | tests/Translation/MoodleTranslatorHasNoBagTest | coded |
| Item 30: translator conformance | tests/Conformance/MoodleTranslatorTest (extends `TranslatorConformanceTestCase`) | coded |
| Item 31: providers come from the tagged iterator and a failure is logged and rethrown | tests/Privacy/PrivacyProviderTaggedIteratorTest (rules in MDL-009) | coded |
| Items 32 and 36: `ErrorListener` receives `FailSafeLogger(RedactingLogger(inner))` where `inner` is never `MoodleLogger`; a failing logger does not change the response | tests/Logging/ErrorListenerLoggerBindingTest (`theErrorListenerNeverGetsMoodleLogger`, `aFailingLoggerNeverChangesTheResponse`, `aFailedBootIsLoggedThroughErrorLogLogger`, `theVersionNoticeUsesTheContainerLogger`) | coded |
| Item 33: a 5xx through the kernel is logged exactly once and `MoodleExceptionRenderer` writes no log line | tests/Http/MoodleExceptionRendererNoLogTest | coded |
| Item 34: level from mapping, then `#[WithLogLevel]`, then default; the Moodle exceptions log at `notice` | tests/Logging/ErrorListenerLevelTest | coded |
| Item 35: the trace has no argument values and nothing is echoed into the page with debugging displayed | tests/Logging/ErrorLogLoggerTraceTest | coded |
| Item 37: there is no after-commit hook; a side effect dispatched inside `transaction()` runs even when the outer transaction rolls back | tests/Database/NoAfterCommitTest | coded |
| Item 38: the builder is mutable, `clone()` branches, and every query goes through `$DB` with the Moodle prefix and delegated transactions | tests/Persistence/Query/QueryBuilderMutabilityTest, tests/Database/MoodleConnectionAdapterDmlTest | coded |
| Items 40 and 42: which statements are counted, the query per family, the trailing `;` and comment on postgres, `RETURNING` hidden by a dollar quote or another literal, the `logslow` boundary with Moodle's margin, the refusals on postgres, every host failure wrapped with its `previous` (postgres, mysql, mssql, DDL, `;`), the unsupported family, the `logall` and `logslow` guards read from the connection, and the delegated transaction | tests/Database/MoodleConnectionAdapterExecuteCountTest | coded |
| Item 40: the framework's connection kit on the site's `$DB` (UPDATE and DELETE of n and 0 rows, a guarded claim inside and outside `transaction()`, DDL after a DML returns 0), on pgsql, mysqli, mariadb (Moodle 4.5, 5.1, 5.2, 5.3) and sqlsrv (4.5, 5.3) | tests/Integration/Database/MoodleConnectionConformanceTest (extends `ConnectionDialectConformanceTestCase`, every case, the updateOrInsert of an identical row included since framework 2.0.0-rc.14) | coded |
| Items 40 and 41: updateOrInsert on an identical row; an identical-row UPDATE counts 1, or 0 or 1 on the mysql family; a real duplicate key and a failed DDL are `MiddagPersistenceException` with Moodle's exception as `previous`; a trailing line comment still counts; a low `logslow` refuses the count and rolls back; the connection's `dboptions` decide the guard (the Engines job with `logslow` 0.000001) | tests/Integration/Database/MoodleConnectionAffectedRowsTest | coded |
| Item 44: the T-SQL pagination, table hints and conflict clause; the ORDER BY added only when the top level has none; `FETCH NEXT 0` reads nothing; the hint taken from the end or before the pagination and placed after every top-level `{table}` and alias, refused for a derived table, a CTE, a table without braces, APPLY, UNION or no FROM, and left alone when written by hand in place; the upsert run as a MERGE batch in TRY/CATCH that selects its count, with DO NOTHING keeping the first row of a key; other families unchanged | tests/Database/MoodleSqlDialectCoverageTest, tests/Database/MoodleConnectionAdapterMssqlTest | coded |
| Item 44 on every engine: a failing upsert is `MiddagPersistenceException` and, on mssql, NOCOUNT is back to what it was; DO NOTHING keeps the first of two rows with one key; an upsert into a missing table is an exception that leaves NOCOUNT as it was; DO NOTHING keeps every row with a NULL key; a locked read over a join returns the joined row; and the shared kit's pagination, row-lock and upsert cases on sqlsrv | tests/Integration/Database/MoodleUpsertAndLockTest, tests/Integration/Database/MoodleConnectionConformanceTest | coded |
| Item 39: nothing under `src/` uses DBAL or reflects into the DML driver | tests/Architecture/NoDbalNoDriverReflectionTest | coded |
| Item 45: an inner atomic or graceful failure rethrows the same Throwable, the outer commit then throws `dml_transaction_exception`, and no write of either boundary is kept; the outermost boundary leaves no transaction open and does nothing to a transaction it did not open (a caller's own transaction stays open and undisposed, a leaked inner transaction fails the commit and is rolled back); a doomed outermost graceful boundary returns the `dml_transaction_exception` | tests/Integration/Database/TransactionManagerNestingTest | coded |

## Consumer impact

- **middag-io/moodle consumers (products):**
  - define `cache.app` as `MoodleMucAdapter(component, area)` in the composition root (the cache area binding of MDL-026), and declare that area in their own `db/caches.php`;
  - catch `TransportExceptionInterface` and `ClientException` or `ServerException` for HTTP calls and test no `null` result;
  - send mail through `MailerInterface` and an `Email`; Cc, Bcc, several attachments and `cid:` images need another transport;
  - keep their strings in the plugin's component with the dotted `validators` keys that `ViolationKeyMap` produces;
  - read the affected-row count from `execute()`: changed rows on the mysql family, and an exception instead of a count with `logall`, with a `logslow` the statement reaches, or on oracle; with a postgres read replica, list the tables a counted statement writes in `exclude_tables`;
  - do not rely on an after-commit hook; a product that must act after commit does it after the outer `transaction()` returns;
  - treat a failure inside a nested `TransactionManager` boundary as fatal to the enclosing transaction: there is no savepoint, and the outer commit throws `dml_transaction_exception`; never return a Throwable from an operation;
  - read server errors from the PHP error log once per failure, with a trace that has no argument values.
- **Moodle boilerplate:**
  - ships the `db/caches.php` area that `MoodleMucAdapter` uses and the cache area binding in its composition root; the guard, the mail transport and the translator come from `MoodleBootstrap::configure()`;
  - ships the conformance subclasses of items 9, 15, 21 and 30.
- **Demo's Moodle shell:**
  - uses the same four adapters (its composition root does the cache area binding, `configure()` binds the rest) and runs the shared `domain/` code, which type-hints Symfony contracts only;
  - shows the refusal answers of the guard and of the mail transport.

## Amendments

- **2026-12-06.** Item 45 states Moodle's nested transaction behaviour, the point framework 2.0.0-rc.14 leaves host-defined in `TransactionManagerInterface`: no savepoint, an inner rollback dooms the outer transaction, and a later outer commit throws `dml_transaction_exception`. The outermost boundary leaves no transaction open and does nothing to a transaction it did not open; a doomed outermost `executeGraceful()` returns the commit's `dml_transaction_exception`. `TransactionManager` is `@api` (MDL-002).
