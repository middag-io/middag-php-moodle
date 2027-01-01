# Upgrading

Support starts at `2.0.0`, the first supported release of
`middag-io/moodle`.

The [`CHANGELOG`](CHANGELOG.md) and the "Consumer impact" section of each
[release](https://github.com/middag-io/middag-php-moodle/releases) record what
changed in each release. They are history, not an upgrade guide.

## Before any upgrade

Every framework-based plugin on a site ships the same versions of the
`middag-io/*` libraries and the same minor of every `symfony/*` package
(compared by minor, `X.Y`): upgrade them together. The library version guard
checks this at each plugin's first boot and the plugin's
`MoodleLibraryVersionCheck` shows a difference in Moodle's status report.

## Installing through Composer at the Moodle root

A plugin can ship its own `vendor/` (a ZIP install) or take its libraries
from the Moodle root vendor directory (Composer at the Moodle root, Moodle
5.2 and newer). A plugin that supports both loads its own autoloader only
when the file exists, in its kernel and composition files and in every file
Moodle includes that names a library class (`lib.php`, `db/tasks.php`):

```php
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}
```

An unconditional `require_once` fails when the plugin is installed at the
root, where it has no `vendor/`.

## Within the 2.0 release candidates

The 2.0 line is not stable yet, and a release candidate may change the
`@api` surface without a deprecation first. Each change is listed here.

### A transaction that the database ended (2.0.0-rc.32)

Needs `middag-io/framework` 2.0.0-rc.37.

`ConnectionAdapterInterface::transaction()`, and `executeAtomic()` and
`executeGraceful()` of `TransactionManager`, now fail when the database ended
the transaction before the commit. Before, they answered as if everything had
been saved.

- **A deadlock that your code catches (MySQL, MariaDB, SQL Server).** The
  server undoes the whole transaction, so the boundary throws
  `MiddagPersistenceException` (`executeGraceful()` returns it) and nothing is
  saved. One exception, on MySQL and MariaDB: when the statement that lost the
  deadlock ran through `$DB` or `DbSupport`, and not through the connection
  adapter, what your code writes after it is saved alone. The boundary still
  throws. What to do: do not catch the failure of a statement to go on in the
  same transaction. Catch it outside, and decide there whether to start again.
- **A change of table inside the transaction (MySQL, MariaDB).** It commits
  what came before it, so the boundary throws at the end. What to do: change
  the tables before or after the transaction, as `db/upgrade.php` does.
- **PostgreSQL.** A statement that failed, and that your code caught, no longer
  undoes the writes that `execute()` had made before it in the same
  transaction. This ended in 2.0.0-rc.33.

A failure that undoes only its own statement, such as a repeated key, was as in
Moodle: when your code caught it, the rest was saved. This ended in 2.0.0-rc.33:
see "The first failure ends the transaction, also when caught".

The boundary asks the server before each commit, which costs two short
statements on MySQL, MariaDB and SQL Server. On PostgreSQL, each
counted write inside a transaction costs one.

### The failure transport of a queue (2.0.0-rc.29)

- `MoodleBootstrap::__construct()` takes `?string $failureTable = null`
  where it took `string $failureTable`, and `failureTable()` returns
  `?string`. A plugin that passes its table changes nothing. A plugin
  without a `moodle-adhoc://` transport, or with another durable failure
  transport, passes no table. An empty string is refused: pass null.
- Without a table, `MoodleBootstrap` registers no factory for
  `moodle-failed://`, and a transport with that DSN fails the compile.
- The compile check reads each `moodle-adhoc://` transport's own failure
  transport, which must be durable: the table transport, or one whose
  factory implements the framework's
  `Middag\Framework\Bus\Transport\DurableFailureTransportFactoryInterface`.
  Before, any `moodle-failed://` transport in the container satisfied every
  queue; a queue whose failure transport is in memory or synchronous now
  fails the compile.
- `MoodleFailureTransport` implements `MessageCountAwareInterface`.
- Requires `middag-io/framework` with the durable failure transport
  contract.

### 2.0.0-rc.33

Needs `middag-io/framework` 2.0.0-rc.41. Read
[its guide](https://github.com/middag-io/middag-php-framework/blob/main/UPGRADING.md)
first, from the version that you have to this one: some entries ask for an
action before the update, and they are not repeated here.

#### `UrlSupport::module()` needs the type of the activity

The second argument is new, and a call with one ends in a fatal error:
`UrlSupport::module($cmid)` is now `UrlSupport::module($cmid, 'quiz')`. The
address that it gave, `/mod/view.php`, does not exist. What to do: look for
`UrlSupport::module(` and add the type.

#### `RouterBridgeSupport::register()` was removed

It did nothing: Moodle finds the `route\api` classes of a plugin by their
namespace. What to do: delete the call. `isAvailable()` and `proxyRequest()`
stay as they are.

#### A database error from the connection is a MIDDAG exception

`ConnectionAdapterInterface` of this adapter now throws
`MiddagPersistenceException` for every failure, of reads and of writes, and the
message has no text of the database. Moodle's exception is in `getPrevious()`.
What to do: catch `MiddagPersistenceException` where you caught
`dml_exception` around the connection, a query builder or a repository.
`DbSupport` does not change: it still throws Moodle's exception.

#### `CacheSupport::getOrSet()` always does the work

With the cache off or failing, it calls the resolver and returns its value,
where it returned `false`. An exception of the resolver reaches the caller,
where it became `false`. What to do: catch it where `false` was read as a
failure of the resolver.

#### The schema adapter takes the column types of the other hosts

`integer`, `bigint`, `smallint`, `boolean`, `bool`, `varchar`, `longtext`,
`decimal`, `numeric`, `date`, `datetime` and `blob` are accepted. A date is kept
as text. Nothing to do.

#### A column that Moodle leaves empty is read as null

Reading the total grade of a course, and some enrolments and files, failed with
a `TypeError`. These properties are now nullable: `GradeItem` `courseid` and
`categoryid`; `Grade` `usermodified`; `StoredFile` `userid` and `mimetype`;
`Enrol` `enrolperiod`, `enrolstartdate`, `enrolenddate`, `expirynotify`,
`expirythreshold`, `notifyall` and `roleid`. In every entity, `getTimecreated()`
and `getTimemodified()` answer null when the row has no time; a new entity still
has 0. What to do: handle null where you counted on a number or a text, and
in an entity of yours that declares `$timecreated` or `$timemodified` again, or
overrides their methods, change the type to `?int`.

#### A new permission enters only the roles that the code names

`CapabilityDefinition` no longer writes `clonepermissionsfrom`, so `$cloneFrom`
copies nothing. A role that has the other permission, such as one that the
school made, does not receive the new one. A role named in `$archetypes`
receives it, which the copy had ignored. What to do: name in `$archetypes`
every role that has to receive each permission that declares `$cloneFrom`,
before a new installation or the upgrade that adds it. A permission that a
site already has does not change.

#### A new role keeps the days of the enrolment, and a last day may be given

Giving another role to a person who was enrolled removed the last day of the
enrolment and moved the first one to now. Both stay. `EnrolSupport::enrolUser()`
and `EnrolmentServiceInterface::enrol()` take `?int $timeend`. What to do: a
class of yours that implements the interface adds the parameter.

#### A file of code in the root of `moodledata` runs only when turned on

`MoodleHookfileLoader` no longer loads a file from the root of
`$CFG->dataroot` unless the setting `dataroot_hookfiles` of the plugin is `1`.
A site that uses such a file stops loading it until then, and
`MoodleDatarootCodeCheck` says so on the status page. What to do: turn it on,
and say the SHA-256 of the file in `dataroot_hash_{file name without .php}`,
on the screen of the plugin or in `$CFG->forced_plugin_settings`. A file with
another hash does not run; with no hash it runs and the check warns. A file
that it includes is not checked. Never put a folder that receives uploads
among the places of hookfiles. A file that answers to whoever includes it, such
as one of routes, goes through `MoodleHookfileLoader::run()`. The rule holds for
any file below `$CFG->dataroot`, also one that another plugin contributes.

#### One and many have their own text

With a number in `%count%`, `MoodleTranslator` chooses the form of a text whose
forms are split by `|`, by the plural rules of the language. The two forms came
out together before. With no number the bar stays in the text. What to do: look
in your language files for texts with both `|` and `%count%`. Where the bar does
not split one from many, write the text without it.

#### The status page says that a plugin does not start

New `MoodleStartCheck`. What to do: return
`new MoodleStartCheck(Kernel::class)` from the plugin's
`<component>_status_checks()` callback, beside the library version check.

#### A message carries plain text, and names arrive as written

`fullmessage`, and the small text of a notification, are the plain text of the
body, not its HTML. `message()` and `notification()` escape the names that they
put in a body; a name in a subject line stays as written. The values of
`MessageService::prepareText()` stay as stored, and its links are ready for
HTML. Nothing to do.

#### Work that Moodle gave up on appears among the failures

A message whose task spent the 12 attempts of Moodle stayed out of every list
and was deleted after four weeks. Listing or counting the failures now moves it
into the failure table. What to do: look at the failures within that time. A
failure transport built by hand takes the component as its fourth argument.

#### A busy lock has its own answer

New `LockSupport::attempt()`, which returns a `LockAttempt`: whether the work
ran, and its value. `execute()` does not change: it still answers null for a
busy resource. Nothing to do.

#### Smaller behaviour of the adapter

- A controller that names only the course, by id or by record, opens the page.
- `Debug` writes on the screen only in a CLI script.
- Reading the next task (`TaskSupport::nextScheduled()`, `nextAdhoc()`) no
  longer leaves it locked.
- Running a scheduled task answers false when the run failed.

#### The error page, the privacy log and the Markdown page

`errorPage()` puts the whole page in its response. The log line of a failed
privacy operation names the operation and the provider.
`PageSupport::pageMarkdown()` cleans the Markdown as Moodle does by default, so
markup that Moodle removes no longer shows. Nothing else to do.

#### Plugin names, file addresses and the enabled answer

A name with `_`, such as `block_course_list`, is a valid `Frankenstyle`
component. `UrlSupport::pluginfile()` encodes the path and the name of the file:
do not encode them before. `PluginSupport::isEnabled()`, `getPluginInfo()` and
`getEnabledPlugins()` say that an installed plugin of a type that Moodle cannot
disable is on. What to do: check code that counted on false for a `local` plugin,
or on a list without them.

#### The API refuses a token in the address

A call with `?wstoken=` is answered with 401, and the text names the header to
use. It is refused also when a header has a token, and there is no option to
accept it again: the address is written in access logs, proxies and the history
of the browser. A page with a session does not change, nor do Moodle's own
web-service addresses (`webservice/rest/server.php`).

What to do: change each system that calls the API of your plugin to send the
token in the `X-Middag-Token` header, before the update. Look for `wstoken=` in
the access log of the site to find who still sends it there, and change a token
that was sent that way.

#### A route of `r.php` is open to other sites

Not new, and not said before: Moodle itself adds `Access-Control-Allow-Origin: *`
to every route that it serves through `r.php`, over what `#[Cors]` of the route
says. What to do: serve a route that only some sites may read through the plugin's
own entry, where `#[Cors]` holds.

#### A blank setting goes back to the default, and each value says its source

`ConfigResolverInterface::get()` takes `$allowEmpty`, and `origin()` is new:
`config.php` (`$CFG->forced_plugin_settings`), the screen, or the default. A
blank value is no value: `has()` answers false for it, and a blank value forced
in `config.php` lets the saved one answer. What to do: pass `allowEmpty: true`
where blank is an answer; a class of yours that implements the interface adds
both.

#### One call ends every session of a person

`AuthenticatorInterface::endAllSessions()` is new, and `MoodleAuthenticator`
ends Moodle's sessions of that user. Web service tokens stay. What to do: a
class of yours that implements the interface adds it.

#### A time typed without an offset is read in the user's time zone

`MoodleBootstrap` binds the time zone of the user; the zone was UTC unless
the plugin bound another. `$CFG->forcetimezone` wins. What to do: check times that a
screen or a program sends without an offset. A binding of the plugin stays. To
keep UTC, register `UtcInputTimeZoneProvider` under
`InputTimeZoneProviderInterface`.

#### A log line says who acted

`MoodleBootstrap` binds `MoodleActorResolver`: `user:{id}`, `cli` or `system`,
where every line said `system`. In the file of a channel, who acted is in the
beginning of the line (`[date] [origin] [who] LEVEL: ...`), so that part changes. A
binding of the plugin stays. It also gives
the trace of each line Moodle's user context: `actorId`, and `onBehalfOfId`
under login-as. A plugin that binds `UserContextResolverInterface` has its own
asked, and in queued work the person of the message. They are ids, never a name. What to do: a program that reads the file accepts the new
values. A line with the id of a person is data of that person: check how long
the log is kept.

#### Work that runs after the commit

`TransactionManagerInterface::afterCommit()` is new. The work runs after the
outermost commit of a boundary of the library, and never after a rollback. In a
transaction opened directly on `$DB` it does not run, and the log says it. What
to do: a class of yours that implements the interface adds it.
`MoodleBootstrap` now binds the interface to `TransactionManager`; a binding of
the plugin stays and can go.

#### Work sent while logged in as another user goes on, within the limit

It was refused. `MoodleUserContext` now names the other user and, in the new
`getImpersonation()`, the administrator and the context of the login-as; the
message runs as the other user with that limit. More work that this message
sends keeps the limit; a `UserContextStamp` written by hand without it is
refused, on the web and in cron. What to do: a resolver of your own adds the
method, and a handler sends its messages without a stamp of its own. Code that
counted on the refusal (`LoginAsDispatchException`) no longer gets it.

#### `write()` no longer writes over a file

`MoodledataFilesystem::write()` refuses a path that has a file
(`MiddagConflictException`) unless the call passes `replace: true`, and a
dataroot that cannot keep a file whole, or refuse a taken path in one step,
refuses the write (`UnsafeStoreException`). What to do: pass `replace: true`
where the code means to overwrite; the constructor takes the two declarations of
`LocalFilesystem` for such a disk. `open()` is new, to read a file in pieces.

#### The address of a file downloads it

`UrlSupport::pluginfile()`, `FileSupport::getFileUrl()` and
`FileService::getUrl()` now give an address that downloads the file. It showed
the file in the page, and what a person sent could then run in the address of the
site. An image in an `<img>` still shows. What to do:

- where a link or an `<iframe>` opens a PDF or an image in the browser, pass
  `forcedownload: false`, only for files that people did not send or that you
  checked;
- the parameter in the address can be taken out by whoever has it, so the
  `{component}_pluginfile()` callback decides: for files that people sent, it calls
  `send_stored_file()` with `true` in place of `$forcedownload`.

`FileAreaHandlerInterface::serve()` has the same new default: a class of yours
that implements it keeps the one that it writes.

#### A repeated key has an error of its own

The connection throws `MiddagDuplicateRecordException`, which extends
`MiddagPersistenceException`, when a unique key is repeated. A `catch` of the
parent still catches it. What to do: inside a transaction nothing is saved after
it, also when it is caught. See "The first failure ends the transaction, also
when caught".

#### A queued message that cannot be read is kept

It was logged and dropped. It now goes, as read, to the plugin's failure table,
and is counted there; `messenger:failed:show` does not list it. What to do: look
at the table when the count is larger than the list, and include the table in
the privacy provider when a payload identifies a person.

#### A lost delivery of a type that waits for a person is not repeated

A queued row that Moodle gives back after a run that died goes to the failure
table when its type is declared `#[Delivery(onLost: OnLost::Hold)]`, or the
application declares it so. It is listed with the failures, and
`messenger:failed:retry` runs it also after the deadline of its type. What to
do: declare the types that must not run twice; the others repeat as before.

#### The first failure ends the transaction, also when caught

A nested boundary that threw, or a statement the database refused, ends the
whole transaction of the library: the outermost call saves nothing and gives
that first failure back. When the outer transaction was opened directly on
`$DB`, the library does not see its end: a failure that the code caught there
does not undo the rest, and the call answers as saved. What to do: catch outside
the outermost call, use `upsert` where a repeated key is expected, and open the
outer transaction with `TransactionManager::executeAtomic()`.

#### A route with a capability key that nobody mapped stops the start in development

`MoodleCapabilityChecker` now says which keys the `MoodleCapabilityMap` has. In
`dev` and `test` the kernel does not start with a route whose key is not mapped,
and the error names both; in production that page is refused and the log warns.
What to do: map every key a route asks for.

#### Every log hides what the application asks to hide

A redactor bound under `SecretRedactorInterface` was read by the framework and
not by `MoodleLogger`, by the line of a failure or by the detail of a failed
task. They read it now. Where there is no container to ask, such as a plugin that
does not start, or work after the commit that fails, the line hides what the
framework hides by itself. What to do: nothing; to hide one more field, bind
`DefaultSecretRedactor` with its name in the first argument.

#### A module of another plugin that fails no longer stops yours

`Kernel::modules()` runs under the framework's `BootIsolateFailurePolicy`. A
module of your plugin that fails in `register()` or `boot()` still stops it. One
whose class is of another plugin of the site is left out, with the ones that
need it, and a `critical` line names it. What to do: nothing, or register a
`BootFailurePolicyInterface` to choose another rule: `BootIsolateFailurePolicy`
with a logger and `isolateOurs: true` keeps the plugin up in every case.

#### The start tells every error at once

A container with more than one problem names all of them, the ones of this
adapter included, in one `InvalidArgumentException`; a single one is thrown as
before. One case is still told alone, before the others: a queue with no durable
place for its failures. The boot that compiles writes one line with the classes that production
leaves out by `#[When]` or `#[WhenNot]`. What to do: a test that expects
`MoodleConfigurationException` for a container with two problems reads the
previous exception.

#### The order of the composition root

`MoodleBootstrap::configure()` comes before `FrameworkDefaults::register()`. The
documentation said the opposite. The two orders give the same services: what the
framework binds by itself is no longer taken for a choice of the plugin. What to
do: nothing, or change the order of the two calls.

#### The cache stays out of a transaction, and rests after a failure

Inside a transaction of the library the cache the application reads is neither
read nor written, and an entry is cleared after the commit. A transaction opened
directly on `$DB` is not seen: what is cached inside it stays, also when it is
undone. After a failure of the cache it is not asked for 30 seconds. A cache
that Moodle cannot open counts as a failure too, and the page goes on; an area
that `db/caches.php` does not declare still throws. What to do:
open the transaction with `TransactionManager::executeAtomic()`, or write to the
cache after the commit.

`CacheSupport` follows the transaction as well, also one opened directly on
`$DB`. Inside it `get()`, `has()` and `getMany()` find nothing, `getOrSet()` does
the work and keeps nothing, and what stores or deletes waits for the commit, and is
dropped when the transaction is undone. In a transaction opened directly on `$DB`,
storing a value deletes the entry instead. It is deleted at once, and not at the
end: another page that reads before the commit may put the old value back, and it
stays until it expires. What to do: open the transaction with `executeAtomic()`,
where the entry is cleared after the commit; and code that stores a value and reads
it back from the cache in the same transaction keeps it in a variable.

#### A log line and an outbound call carry the id of the request

`MoodleLogger`, bound by `MoodleBootstrap`, ends each line with `_trace`: the
request id, the plugin version, the environment and the event. The line of a
failed request, in the PHP error log, ends its first line the same way. The
beginning of the lines of these two does not change. The HTTP client sends `X-Request-Id` in its calls.
What to do: a parser of whole lines, or a remote system that refuses unknown
headers, has to accept them.

#### A script turns on the detailed log of one part

The `debug` lines of one part of the plugin can be turned on for up to 60
minutes, without a change in the code. A part is the module of a channel of the
framework's `LoggerFactory` that has the plugin's `DebugSwitch`; the default
logger still follows the debugging level of the site. What to do, to offer it:
add `cli/debug_log.php` to the plugin, which defines `CLI_SCRIPT` and ends with
`exit(\Middag\Moodle\Logging\DebugLogCli::run(\local_example\Kernel::class, $argv))`.
Then:

```bash
php cli/debug_log.php orders --minutes=30
php cli/debug_log.php orders --off
```

Register the factory in the composition root too: the default one of the container
is disabled and writes nothing (the script says so). Autowiring gives it the
`DebugSwitch`, as `$debug`, and the plugin's `SecretRedactorInterface`, as
`$redactor`:

```php
$builder->register(LoggerFactory::class, LoggerFactory::class)
    ->setAutowired(true)
    ->setArgument('$basePath', $CFG->dataroot . '/local_example/log');
```

The state is in the plugin's `cache.app`. Bind it to a cache that every server
shares (`MoodleMucAdapter`); with the default one, a directory of the server, run
the script on each server, as the system user of the pages.

#### A recurring command run by hand does not run over cron

`middag:recurring:run` takes the lock that cron takes on the scheduled task of
the command. Over a run that did not end it does nothing and answers 3.
What to do: a script that reads the exit code learns the 3.

New: `RecurringCommandCli` runs it from a script of the plugin. Add
`cli/run_recurring.php`, which defines `CLI_SCRIPT` and ends with
`exit(\Middag\Moodle\Bus\RecurringCommandCli::run(\local_example\Kernel::class, $argv))`:

```bash
php cli/run_recurring.php CleanOrders --by="Ana, ticket 12"
```

It runs with no current user, as cron does, and the log says who asked. Moodle's
own `admin/cli/scheduled_task.php` goes on working, and does not say it.

#### The HTTP client only calls `https://`

`HttpClientInterface`, bound by `MoodleBootstrap`, follows the framework: an
`http://` destination is refused, also in development and behind a proxy that
speaks `http`. What to do: change the configured addresses to `https://`.

#### Moodle's privacy tool reaches the places of personal data

`PrivacyProvider` calls the places of personal data of the framework
(`PersonalDataPlaceInterface`) for the user context of the person, after the
repository and the providers. A repository, a provider or a place that fails
does not stop the others, and Moodle then reports the component as failed. What to do, for a plugin that
declares a place: list its tables in the metadata.

#### A failed e-mail says who did not get it

The mailer throws `RefusedRecipientsException`, with `refused`,
`delivered` and `unknown`. Its text has no address and no subject. It has
Symfony's `TransportExceptionInterface`, and is not Symfony's
`TransportException`. What to do: catch the interface, and read the lists in
place of the text.

#### A Moodle form shows a choice that is not offered any more

`MformRenderer` puts what the record holds in the list of a select, a list of
many, a radio and a record picker, marked "Not available" when nobody may choose
it any more. Before, the browser took the first option, and saving another field
changed the value. A radio now has one element for each option, and a picker
sends the page only what Moodle's autocomplete reads: `source`, `scope` and
`saved` were drawn as options. What to do: say what the record holds with
`saved()` in the forms that change a record, and build the mapper as
`new MformFieldMapper($entitySources)` so that a picker shows the name and not
the id.

The label of a field, `->label('form.title', 'local_example')`, now shows the
text of the language of the person. It showed the code. A text with no
translation still shows its code. What to do: nothing; to have the log name such
a text, take the mapper from the container, by its class, in place of building
it.

A list that the person emptied is now read as empty. Moodle's form sends a text
of its own for it, `_qf__force_multiselect_submission`, and the form was refused.

#### `createUser()` can tell other plugins about the new account

`UserService::createUser()` takes `notify:`, off by default. With `true`, Moodle
fires `\core\event\user_created`, after the profile fields are saved.
Without it nothing changes: an account is
created without the event, as before.

What to check: a class of yours that implements `UserServiceInterface` adds the
parameter to its `createUser()`.

#### `UrlSupport::isExternal()` answers external for an address it cannot read

Also for one that is incomplete, or that is not `http` or `https`. A relative
address stays internal. What to do: nothing, unless you relied on its answer for one
of these.

#### `suspend()` reaches every enrolment of the course

It writes every enrolment of the person in the course, through the plugin of each
enrolment method, so Moodle's event fires. It
answers `true` only when every one was changed. `reactivate()` goes through the
plugin too, and reopens one enrolment, the oldest, as before. So a person with
more than one does not get back what they had, and stays out when the oldest one
has ended. What to do: review
listeners of `user_enrolment_updated`, which now run.

#### Each temporary attachment has a folder of its own

`MessageSupport::createTempAttachment()` copies into a request directory, where
it used one shared folder under the file name. Nothing to do.

#### The JSON of an entity has no credential

`toArray()` and the JSON of an entity leave out `password` (of `User` and of
`Enrol`), `secret` (of `User`) and `enrolmentkey` (of `Group`). `toRecord()`
keeps them. What to do: code that read one of them from the array uses the
getter.

#### `createUser()` takes the password of the object as plain

`updatepassword` is now `true` by default, as in Moodle: the password is checked
against the site policy and hashed. Moodle's "not cached" value is never hashed.
What to do: a caller that hands a ready hash passes `false`.

#### `createUser()` honours `$nologin`

With `true` the account is created with the sign-in method `nologin`. What to
do: review accounts that were created with the parameter.

### 2.0.0-rc.34

Needs `middag-io/framework` 2.0.0-rc.42. Read
[its guide](https://github.com/middag-io/middag-php-framework/blob/main/UPGRADING.md)
first: what it says of the mail, of the redirects, of the log and of the files holds
here, and is not repeated.

#### An address of the internal network asks for the guard of the plugin

The HTTP client of the container refuses an address that is not public, in IPv4 and in
IPv6, on the first request and on each redirect. Before, only the list of the site
(`curlsecurityblockedhosts`) decided.

Who is affected: a plugin that calls a system of the internal network, in a site that
took a range out of that list on purpose. What to do: give that system a client of its
own, which names it. It accepts that host and no other private one:

```php
use Middag\Framework\Http\HttpClientFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

$builder->register('local_example.erp_client', HttpClientInterface::class)
    ->setFactory([HttpClientFactory::class, 'create'])
    ->setArguments(['$maxRetries' => 0, '$internalHost' => 'erp.example.org']);
```

This client does not read the proxy nor the blocked hosts of Moodle, and is not
refused inside a transaction: call it after the commit.

#### An e-mail or a call to another system is refused inside a transaction

It holds inside `transaction()`, `executeAtomic()` and `executeGraceful()`, also when the
core of Moodle had already opened a transaction around them.

It does not hold when only the core has a transaction open, with none of these three
calls inside it, as in an observer that writes with `$DB`. The library does not see that
transaction: the e-mail and the call go out at once, even if Moodle undoes the rest
later, and `afterCommit()` does not run.

What to do, in an observer: send a message to `moodle-adhoc://`, and let its handler send
the e-mail or make the call. The message is a row, saved with the transaction of Moodle and undone
with it. When the library opened the first transaction, `afterCommit()` works too. The
text of the exception says which of the two it is.

#### A required column that is left out of a write is refused

Moodle creates a required column of short text (`TYPE="char" NOTNULL="true"`) with an
empty default, so a row without it was saved with an empty text. Through the
connection, a query builder or a repository it now throws `MiddagPersistenceException`
with the name of the column. `$DB` and `DbSupport` do not change.

What to do: give the value. When empty is right, write it: `'name' => ''`. An upsert that
only changes a row that exists needs the column too, because the statement is an
`INSERT`: name it, or use an `UPDATE`. In `insert()` the key has the case of the column:
Moodle leaves out `'NAME'`, so it is refused.

#### The rules of the framework hold for the mailer of the plugin

The `MailerInterface` of the container went to Moodle without them. Now a line break in
the subject, and a page with no plain text, throw `UnsendableEmailException`; each
message that Moodle accepted leaves one line in the log; and a `MailDestination` that the
plugin binds is obeyed. What to do: call `text()` beside `html()`.

With the mail of the site off (`$CFG->noemailever`), one warning for each message says
that it was dropped. The sending still ends with no error.

A plugin counts as production in every site, so the library sends to nobody else by
itself. A test site protects the real people with the settings of Moodle, in
`config.php`, and they hold for the mail of the plugin, in a page and in the queue:

```php
$CFG->divertallemailsto = 'team@example.org';
$CFG->divertallemailsexcept = 'tester@example.org';
// or, to send nothing:
$CFG->noemailever = true;
```

#### A plugin that did not start answers 503

`Kernel::handle()`, `handleReturning()` and `handleRequest()`, and so the native router
bridge, answered with the exception. They answer 503 with `Retry-After`, as a page or
as the error envelope, and the cause goes to the log. The message of
`KernelBootException` has the cause only in a command. What to do: a client that looks
for a 500 there looks for a 503. Code that reads the cause uses `getPrevious()`.

#### A plugin does not start while Moodle is installed or updated

Every static call of its `Kernel` throws `KernelBootException` until the versions are
written, also where the plugin had already started. The callbacks in `HostCallback` go on
with their neutral value, and a `settings.php` that asks the `Kernel` catches the exception.

What to do: look in `db/install.php`, `db/upgrade.php` and in the classes that they call
for `Kernel::get()`, `Kernel::init()` and the facades. Use `$DB` and the functions of Moodle there, or
queue an adhoc task that does the work after the update. An update that died does not
stop the plugin for ever: Moodle says until when it holds the site.

#### The line of the log has another shape

One record is one line of the library. The trace is now apart from the fields, and after them:
`[order=9] [_trace={...}]`. The id of the request stays when the line is cut. A line
break that somebody typed is written as text. The stack of an exception still has lines of its own, and
`debugging()` of Moodle adds its own stack after the line of `MoodleLogger`. The origin says the way in (`cli`, `web`, `rest`) and no
longer the network address. What to do: change what reads these lines.

#### `MoodledataFilesystem` compares what it wrote

Each write is read back, and one that differs throws `ContentsChangedException`.
`write()` takes the digest of the contents as its fourth argument. It costs one more
reading for each file. What to do: nothing. A plugin that writes many large files turns it off with
`compareAfterWrite: false` in the constructor.

#### A lost delivery is told

When a process dies in the middle of a message and Moodle runs the row again, the log
has one warning. What to do: say in the type what happens then, with `#[Delivery]`.

#### Reports of errors with nowhere to go are told

With `SentryErrorReporter` bound and no DSN, the log says it once for each compile of the
container. What to do: set `SENTRY_DSN`, or take the reporter out. Read first what
"Reports of errors" in `API-STABILITY.md` says of `sentry/sentry` inside Moodle.

#### A script that asks with nobody to answer receives no

`RecurringCommandCli`, `DebugLogCli` and the removal of `FailedMessagesCli` took the default
of a yes or no question when no terminal was there, and it may be yes. The answer is now
no, the code is 3, and the script says which option confirms. What to do: give that
option in the schedule. `messenger:failed:remove --class-filter` asks also with `--force`: in
a schedule, use `--force` with the ids or with `--all`.

#### The logger of the plugin cannot stop who writes

Who asks for `LoggerInterface`, by the constructor or by `Kernel::get()`, receives the
framework's `FailSafeLogger` around the logger that the plugin binds. When that logger fails, a short line
goes to the error log of PHP and the work goes on. It holds for a class, for an alias and for a
synthetic service, and `$container->set(LoggerInterface::class, ...)` in the ready
container still works. What to do: nothing, unless your code expects the class of that logger from
`LoggerInterface`: ask for it by its own class. `$container->get(LoggerInterface::class)`,
read from the container itself, can give the logger with no protection. From
`middag-io/framework` 2.0.0-rc.43 on, a plugin that decorates a synthetic logger of its own
receives an error when the container compiles, and the error says what to do.

#### A field with a name of the trace leaves the line

`level`, `requestId`, `version` and `environment` in the fields of `MoodleLogger` leave
the line, because the trace has them. What to do: give another name, such as
`documentVersion`.

#### A lost deadlock that your code caught says that the transaction ended

On MySQL, MariaDB and SQL Server the error of the boundary is now "The database ended the
transaction before its commit", with the failure of the statement in `getPrevious()`. It had
only the failure. On PostgreSQL nothing changes: the server goes back to a savepoint of
Moodle, and the error is the one of the statement. In all of them nothing is saved.

### 2.0.0-rc.35

#### `messenger:failed:retry` uses the console of the library

The command uses the console of the library, as the others do. A call that is wrong, such as
an option that does not exist, now ends with 2, where it ended with 1. What to do: a script
that reads the exit code learns the 2. A retry of all the messages, with `--force` and no id,
goes on working with nobody at the terminal. With `-vv`, `messenger:failed:retry` and `messenger:failed:show`
write the fields of the message as they are, so do not keep that output where others read it.

#### A module that is off does not start

A module of `Kernel::modules()` whose `isEnabled()` answers false ran `register()` and `boot()` all the same.
Now it runs neither, and neither does one that needs it. The start that compiles the container writes one
`warning`, `[boot] Modules that are off`, with each name and its reason. What to do: look at what
`isEnabled()` answers in each module of the plugin. One that runs today and answers false stops running. A module
over `AbstractModule` gives its reason in `whyDisabled()`, which never holds a secret. Only `register()` and
`boot()` stop: the handlers, the scheduled tasks and the routes of the module go on, so one that has to stop
them too asks `isEnabled()` there. Each start asks `isEnabled()` again, and the log says it only when the
container is compiled.

A module that needs one that is in no list of the plugin now fails the start, as `ModuleLoader` of the framework
does; one of another plugin is only left out. The whole plugin stops, not only that module: every page of it
answers `503`. The names are compared letter by letter, so `Billing` does not find `billing`. What to do: list
the module, take the name out of `getDependencies()`, or write it as the other module does.

#### A recurring command that fails in cron reaches the tool of errors

The `ErrorReporterInterface` that the plugin binds now receives the failure of a scheduled task over
`AbstractRecurringCommandTask`, once, with the code `work_failed`. It received only the one of a command run by
hand. What to do: when your own code reports these failures too, remove it, or each one arrives twice.

#### Work that Moodle gave up on is kept also when nobody looks

A message whose task spent the attempts of Moodle moved into the failure table only when somebody listed or
counted the failures, and Moodle deletes the row after four weeks. Now each run of a queued message
of the plugin moves them too: up to 50 at a time, the oldest first, and once a minute in each process
of cron. One that cannot be read stays where it is and holds no other back; the log has at least how many, as one look
reads up to 500 rows, in one `error` a day, and listing the failures writes a line for each. What to do: nothing. The failure table can grow without a
command: look at it from time to time.

#### The first start of a new version leaves a line in the log

The plugin writes `version_started` when it starts, once for each version that Moodle installed, after the upgrade,
as a `warning` in the error log of PHP or in the logger that the plugin binds. The last version is kept in the
setting `middag_started_version` of the plugin, so a purge of the caches does not repeat the line. Moodle removes it with the
plugin. What to do: nothing. An alert on every `warning` leaves this one out. Under `PHPUNIT_TEST` nothing is
written.

#### A text that no language has is said in the log also when a service asks for it

The key shows and the page goes on, as before. Now `MoodleTranslator` says it in the log, as the label of a
field already did: once for each version of the plugin and each language. Both go to the error log of PHP, or to
the logger that the plugin binds. The label went to the default logger, which writes a `warning` only on a site with debug
on. A purge of all the caches forgets what was said, so the lines come again after it. What to do: look for
`A text has no translation` in the log after an update. An id that is a sentence says nothing.

### 2.0.0-rc.36

Needs `middag-io/framework` 2.0.0-rc.45.

#### The messages of the queue are in the privacy tool

A plugin with a failure table has one more place of personal data, `middag.messages`: its messages in the failure
table and in the adhoc tasks. The export of a person has the messages that carry their data, and the name and the
time of the ones that they only sent. A request to delete removes the ones that failed and carry their data.

What to do:

- a message that carries data of a person, and not only ids, implements `PersonalMessageInterface` of the
  framework. Without it, only who sent the message is found;
- the plugin needs a `classes/privacy/provider.php` that delegates to `PrivacyProvider`. One with a `null_provider`
  is not asked. Declare the failure table in its `get_metadata()`;
- if the plugin already erases that table in a provider of its own, take that part out, so the export does not show
  each message twice. A place of the framework over the same table takes the name `middag.messages` instead;
- a plugin that keeps its failures in a transport of its own, with no failure table, does not get this place: its adhoc
  tasks stay out of the privacy tool. Declare a place of your own over them;
- every user of the site now has the plugin in the list of a request, as with any place of personal data.

Two limits. **Moodle has nowhere to say what a request to delete left**, so the export says it, in each message that
stays and why, and the log of the plugin has the numbers. **The failure table does not say that a message is being
repeated**: do not run `messenger:failed:retry` during a request, or a message that fails again comes back.

#### A form of Moodle with a file is accepted

A form that a controller receives as an argument, drawn by `MformRenderer`, refused every file, and also a field left
empty. Now the field has a `FileValue`, or null with no file, and `DraftFileValueMapper::saveToFileArea()` stores it.
What to do: if your controller changed the number of the draft area by hand before `hydrate()`, take that out.

#### A refused commit is an error of the library

`transaction()` and `TransactionManager` give a `MiddagPersistenceException` (or its `MiddagDuplicateRecordException`)
when the database refuses the commit. Before, the exception of Moodle came out. What to do: code that catches
`dml_exception` around one of them catches `MiddagPersistenceException`; the one of Moodle is in `getPrevious()`. A single `execute()`
outside a transaction left the one of Moodle open after such a refusal, and now it does not.

#### The text of an e-mail arrives as it was written

`email_to_user()` reads the text of a message as HTML, so "Ana <ana@example.org>" arrived as "Ana", and nothing after
"Ana <3" arrived. The library escapes the text before it hands it over. What to do: if your code escapes the
text of an `Email` by hand, take that out, or `&lt;` arrives written like that. The subject and the HTML do not change.

### 2.0.0-rc.37

Needs `middag-io/framework` 2.0.0-rc.46: read its notes too. One of them changes what `sum()` and `avg()` of the
query builder give.

#### A recurring command that goes to the queue has one run at a time

The turn of a recurring command ended when the command was sent to the queue, so the next one was sent while the one
before waited there or ran. Now the next one is skipped, with a warning in the log, until the work ends, fails for the
last time, or gives no news for the total time of its type, 24 hours at the most. `run_recurring.php` answers 3 in that
time, as it does over a run of cron.

What to do:

- nothing, in most plugins. The turn is a setting of the plugin, `middag_turn_` and the id of the command, and Moodle
  takes it out with the plugin;
- a command that must start again while the one before runs: let it dispatch the work, in one message for each part;
- see that cron runs the ad hoc tasks. When it does not, the command waits up to those 24 hours;
- a copy of the site made while a run was in the queue has that run and its turn. If you empty the queue of the copy,
  the command waits there until the time of the turn.

#### A task with no time of creation has a date in the privacy tool

Moodle has zero there in an ad hoc task from before it kept the time, and the export said 1970. Now it says when the
task was to run.

### 2.0.0-rc.38

Needs `middag-io/framework` 2.0.0-rc.48: read its notes from 2.0.0-rc.47 on. A redirect to another site, on an Inertia
visit, is a full page visit now, so a common `redirect()` to a payment page arrives. `props['meta']` of a form is an
object.

#### A failure of a recurring command is not repeated beside another run

`messenger:failed:retry` ran it even when another run of the same command was going on. Now it repeats nothing then,
says so and answers 3, and the message stays in the failures with the same id.

What to do: a script that repeats failures reads the 3 as "try later".

#### A date, a duration and the tags of a Moodle form are accepted

A form that `MformRenderer` draws and that a controller receives as an argument refused every date, every date with its
time, every duration and every list of tags, also when nobody touched the field. A record with a date, or with tags, did
not even open. Now each one arrives as the form reads it:

- **a date** is `2027-03-09`, and a day that does not exist is refused;
- **a date with its time** is in the zone of the person, and carries its offset: `2027-03-09T14:35-05:00`. An hour that
  the clock of the person skips is refused. In the hour that comes twice, it is the first one;
- **a duration** is in seconds;
- **the tags** are a list in which the person writes, and no longer one text box.

What to do:

- a date, a date with its time or a duration that is not required now has the box of Moodle that turns it on. While the
  box is off, the field is null. Make the field required if it always has a value;
- if your controller put the boxes together by hand before `hydrate()`, take that out;
- a date with its time that your record holds with no offset is read in the zone that `InputTimeZoneProviderInterface`
  gives, which is UTC until your plugin binds another. It is shown in the zone of the person;
- give a date as `2027-03-09`, and a date with its time as `2027-03-09T14:35`, with or without the offset, or as a
  database gives it, `2027-03-09 14:35:00`. An object of PHP and a number of seconds work too, and a duration is a whole
  number of seconds. Any other value, in the record or as the default, is an error that names the field: shown as empty,
  it would be lost when the person saves.

What to know:

- a year that Moodle does not offer (before 1900 or after 2050) is in the list when the record has it, so a date with no
  end, as `9999-12-31`, is saved as it was. Next to a year that is more than 200 years away from those, the button of
  the calendar is hidden, because it would leave the field with no year;
- the boxes of Moodle have no seconds: `14:35:27` is saved as `14:35:00`;
- a record that holds the second of an hour that comes twice, at the end of daylight saving time, is saved with the first;
- a required date with no value opens with today, and is saved so if nobody changes it.

#### A form of Moodle that comes back with an error shows what was written

A number that was left empty came back as 0, and saving again stored the 0. An e-mail or an address with a mistake came
back empty. Now each field shows what the person wrote. Nothing to do.

#### The conditions of a field hold in a form that Moodle draws

`MformRenderer` showed every field, also the ones that a condition hides, and only the server applied the conditions.
Now the page applies the four of them: `visibleWhen`, `hiddenWhen`, `requiredWhen` and `disabledWhen`, with every
comparison, as the page of `@middag-io/react` does. The script goes by `$PAGE->requires->js_amd_inline()`, so the page
prints it with its footer, and the answer of a form that Moodle opens in a window has it too. With no JavaScript, the
page shows every field, as before.

What to do:

- **a condition that reads a date, a date with its time, a duration or a file is refused now**, with an
  `InvalidArgumentException` that names the two fields, when the form is drawn. Moodle draws those in more than one
  box. Make the condition read a checkbox or a list that says the same, or draw the form with the Inertia renderer;
- if your page has a script of its own, or a `hideIf()`, that hides the same fields, take it out;
- a radio with no choice now comes in `validated()` as null, as every other field left empty. Before, its key was not
  there;
- a form that erases its hidden fields says so before the person saves, from `middag-io/framework` 2.0.0-rc.48 on. The
  text is in English until the language file of your plugin has the strings `middag_form_emptied_title` and
  `middag_form_emptied_text`.

### 2.0.0-rc.40

- `deleteItem()` and `deleteItems()` of `MoodleMucAdapter` answer `false` when the store of Moodle kept the entry, as the
  file store does in a folder that the process cannot write. They answered `true`. The log has the key. When the store
  kept that one entry, the others are cleared and the cache goes on. When it takes no write at all, as a Redis server that
  only reads, the whole cache waits 30 seconds, and no other entry is cleared until then. A process that goes on, such as a worker, tries that one again after 30 seconds, at its next
  write or clearing in the cache. A short request does not, and the old value may be read until it expires.
- `clear()` of an adapter with no namespace answers `false` when Moodle did not purge the area, or nothing says whether it did,
  with the cause in the log. It answered `true`. The cache is not asked for 30 seconds then.
- All of them answer `false` also when the store of the area is not ready, such as a Redis server that is down, and Moodle
  gave its file store in its place without saying it. They answered `true`, and the old values came back with the server. The
  log has the store, once in each request. The cache goes on with what Moodle gave.
- While Moodle has its cache turned off, as in an install, a clearing answers `true`: nothing is there.
- Some failures are still not seen: see the last amendment of
  [MDL-028](docs/decisions/MDL-028-host-infrastructure-adapters.md). The purge of the administration does not change.
- `middag-io/framework` 2.0.0-rc.52 is the lowest: update the two together.

### 2.0.0-rc.39

#### Eight types are internal

They go on working, with no promise: they may change in any release.

| Type | What to use |
| --- | --- |
| `Mail\MoodleMailTransport` | `MailerInterface` of Symfony |
| `Http\MoodleInputTimeZoneProvider` | `InputTimeZoneProviderInterface` of the framework |
| `Output\MoodleView` | `Output\Contract\ViewAdapterInterface` |
| `Runtime\MoodleEnvironmentHint` | `Environment` of the framework |
| `Domain\Course\CourseDto`, `Domain\User\UserDto` | `Course`, `User`, or a class of the plugin |
| `Domain\Grade\GradeDto`, `Domain\CustomField\CustomFieldValueDto` | A class of the plugin: nothing in the library returned them |

`MoodleBootstrap::configure()` binds the first three. What to do: take their names out of the code of the plugin.

`Settings\AbstractSetting` stays public, and is not an extension point in `2.0.0`: declare a setting with the classes of
`Settings\Type`. The parameter `$host` of `MoodleSessionStorage` is internal.

#### Breaks

- `email()` of `MessageServiceInterface` and `MessageService` has no `$courseid`: `$attachments` is now the fifth argument.
  To find the calls, search the plugin for `email(` on that service. Take the fifth argument out when it is the course: an
  integer there now throws a `TypeError`. A class of yours that implements the interface needs the new signature too.
- `AbstractMoodleEntity::asStdClass()` left: use `toRecord()`.
- `dropIndex()` on Moodle throws when `$fields` is empty: pass the columns of the index, in their order. An index that does
  not exist is no longer an error.
- The minutes of a `Settings\Type\Time` setting have the key `{key}_minutes`, with no plugin name in it. The update puts a time
  that was already saved, the hour included, back to the default: save the setting again after it.
- The fields `native_select` and `autocomplete` of a Moodle form are lists: a value that is not in the options is refused.
- **A general value fixed in `config.php` no longer locks an entity that has its own.** The closest value wins: `{key}_{entity}`
  fixed in `config.php`, then saved on the screen, and only then `{key}`. To force an entity, fix `{key}_{entity}` in
  `config.php`. The answer changes with no error, so [list who is affected](#settings-whose-answer-changes) before the update.
- `MoodleInertiaBootstrap::htmlBootstrap()` has no `$attr`: take the last argument out, and the third one of your closure.
- `messenger:failed:retry` with no terminal and no `--force` repeats nothing, and ends with 3, or with 1 when it has no id: a
  script passes `--force`.
- A body that a page cannot read has another status: 415 for another format, such as XML, and 413 for a form over the
  `post_max_size` of PHP.
- `middag-io/framework` 2.0.0-rc.49 is the lowest: update the two together. Its
  [`UPGRADING.md`](https://github.com/middag-io/middag-php-framework/blob/main/UPGRADING.md) has the rest.

#### Settings whose answer changes

Save this script at the root of Moodle, beside `config.php`, and run it **with the version that is installed today**:

```php
<?php

define('CLI_SCRIPT', true);

require __DIR__ . '/config.php';

foreach ($CFG->forced_plugin_settings ?? [] as $plugin => $forced) {
    foreach ($DB->get_records_menu('config_plugins', ['plugin' => $plugin], 'name', 'name, value') as $name => $own) {
        for ($end = strrpos($name, '_'); $end; $end = strrpos(substr($name, 0, $end), '_')) {
            $general = substr($name, 0, $end);

            if (isset($forced[$general]) && (string) ($forced[$name] ?? '') === '' && (string) $own !== (string) $forced[$general]) {
                echo $plugin, ': ', $name, ' wins over ', $general, in_array('', [(string) $own, (string) $forced[$general]], true) ? ', only where the setting accepts a blank' : '', PHP_EOL;
            }
        }
    }
}
```

It says the names and never the values, and removes nothing. It may name too much: `payment_key_mode` looks like the entity
`mode` of `payment_key`. To keep the general value for an entity, remove its own value on the screen, or fix
`{key}_{entity}` in `config.php`.

## From 2.0.0

Each MAJOR release after `2.0.0` adds an entry here: what changed in the
`@api` surface and what a consumer does about it, with the old and the new
symbol. A change that can be deprecated first is announced in a MINOR, as
[`API-STABILITY.md`](API-STABILITY.md) states.

No entries yet.
