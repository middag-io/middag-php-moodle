---
title: 'Messenger on Moodle: an adhoc-queue transport, a one-envelope task over the Symfony Worker, and recurring commands projected to db/tasks.php'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [moodle, bus, tasks, scheduler]
deciders: [leadership]
decision: 'Moodle queues messages through MoodleAdhocTransport (a Symfony TransportInterface over adhoc tasks, tagged messenger.receiver by the framework configurator, honouring DelayStamp), runs each one in AbstractMessengerAdhocTask, which drives the Symfony Worker over a one-envelope receiver with the official retry and failure listeners and never rethrows except when the retry or failure send itself fails or the boot fails, keeps failed messages in MoodleFailureTransport (a ListableReceiverInterface over a table the consumer declares in its own db/install.xml, read by messenger:failed:* through FailedMessagesCli), and projects #[RecurringCommand] declarations to hand-written db/tasks.php rows through ScheduledTaskProjection, which reads the attributes without booting anything and refuses what Moodle cron cannot express when the container compiles and when the row is built.'
related: [middag-php-framework:FW-008, middag-php-framework:FW-001, middag-php-framework:FW-012, middag-php-framework:FW-015, middag-php-framework:FW-020, middag-php-framework:FW-022, middag-php-framework:FW-024, MDL-026, MDL-028]
enforced_by:
  mdgstan: []
  docs: []
---

# MDL-027: Messenger on Moodle: an adhoc-queue transport, a one-envelope task over the Symfony Worker, and recurring commands projected to db/tasks.php

## Context

FW-008 gives every host the same Messenger model: one bus, routing by `#[AsMessage(transport:)]`, the Symfony `Worker` built by `WorkerFactory`, the official retry and failure listeners, and `#[RecurringCommand]` declarations read through `RecurringCommandCatalog`. A host plugs in with three parts: a transport, a receiver per tick and a task base. This record fixes those parts for Moodle.

Moodle has its own queue and its own runner, and both shape the design:

- **The queue is the `task_adhoc` table, and cron is its consumer.** Moodle's cron picks a due adhoc task, sets up its user, calls `execute()` and deletes the row on return (`lib/classes/cron.php` 4.5 `:461-528`, 5.3 `:462-534`). Cron takes a lock on the row before it runs it. A cron run has no Symfony `Worker` loop, so each task carries exactly one envelope.
- **Moodle retries a failed adhoc task by itself, and bounds the retry.** When `execute()` throws, `\core\task\manager::adhoc_task_failed()` reschedules the same row with a delay that starts at 60 seconds, doubles on each failure and stops at 24 hours (`lib/classes/task/manager.php` 4.5 `:1087-1121`, 5.3 `:1397-1431`). A row has 12 attempts by default (`lib/classes/task/adhoc_task.php` 4.5 `:50`, 5.3 `:49`), a row with none left is no longer selected (`manager.php` 4.5 `:749`, 5.3 `:948`), and Moodle's cleanup deletes it after `$CFG->task_adhoc_failed_retention`, 4 weeks by default (`manager.php` 4.5 `:57`, `:1772-1776`, 5.3 `:56`, `:2134-2138`). A task that throws after Symfony's `SendFailedMessageForRetryListener` already queued a retry therefore runs the message twice.
- **A queued task can carry a user.** `adhoc_task::set_userid()` makes cron run the task as that user. When the user is missing or not active, cron marks the task failed and deletes the row without calling `execute()` (`cron.php` 4.5 `:479-503`, 5.3 `:481-510`; `adhoc_task.php` 4.5 `:126-128`, 5.3 `:131-133`).
- **A scheduled task row is a clock expression.** `db/tasks.php` rows hold five cron fields. Moodle reads the file at install and upgrade (`manager.php` 4.5 `:101-133`, 5.3 `:130-162`), and again whenever it needs a task's default: `get_default_scheduled_task()` (`manager.php` 4.5 `:607-613`, 5.3 `:798`) serves `scheduled_task::has_default_configuration()` and the scheduled-task admin pages. It keys a row by task class name (`get_scheduled_task()`, `manager.php` 4.5 `:496-505`, 5.3 `:679-688`), evaluates the fields in the server time zone (`lib/classes/task/scheduled_task.php` `:538` on both lines) and understands a small set of tokens (`eval_cron_field()`, `:420-500` on both lines). An expression it cannot evaluate yields no valid value and the task gets `NEVER_RUN_TIME` (`:548`): the task silently never runs. On install and upgrade Moodle stores the plugin's new version before it reads `db/tasks.php` (`lib/upgradelib.php` 4.5 `:734`, `upgrade_component_updated()` `:619`).

## Decision

### The transport: `MoodleAdhocTransport`

1. `Middag\Moodle\Bus\MoodleAdhocTransport` (`final`, `@api`) implements Symfony's `TransportInterface`, as FW-008 requires of a host transport. `MoodleAdhocTransportFactory` (`@internal`) builds it from the DSN `moodle-adhoc://<name>` with the option `task`, a subclass of `AbstractMessengerAdhocTask`; the Symfony option `transport_name` is the name it is registered under, the host part of the DSN must equal it, and the factory throws `InvalidArgumentException` otherwise. `MoodleBootstrap::configure()` registers the factory tagged `messenger.transport_factory` (MDL-026). The consumer declares the transport in `MessengerOptions`, so the framework's `MessengerConfigurator` registers `messenger.transport.<name>` tagged `messenger.receiver` with `alias`, and adds it to the senders locator, the retry strategy locator and the failure transports locator, which is how the official listeners resolve it by name:

    ```php
    new MessengerOptions(
        transports: [
            'async' => new TransportOptions(
                dsn: 'moodle-adhoc://async',
                options: ['task' => \local_example\task\async_task::class],
                retryStrategy: ['max_retries' => 3],
            ),
            'failed' => new TransportOptions(dsn: 'moodle-failed://default'),
        ],
        failureTransport: 'failed',
    );
    ```

    The transport takes the `AdhocServiceInterface`, the task class, the transport name and a `SerializerInterface` (default `CommandSerializer`, FW-008).
2. `send()` accepts only a message that implements `CommandInterface`. Anything else throws `Symfony\Component\Messenger\Exception\InvalidArgumentException` before a task is created.
3. The task's custom data is the encoded envelope (`body` and `headers` from the serializer) plus the key `transport` with the transport name. Only the stamps that `CommandSerializer` writes survive (FW-008); the task never sees any other.
4. `DelayStamp` is honoured. A delay above zero sets `adhoc_task::set_next_run_time()` to the Moodle clock time plus the delay in milliseconds divided by 1000 and rounded up; no `DelayStamp`, or a delay of zero or less, leaves the next run time unset, which Moodle's `queue_adhoc_task()` turns into "due now" (`manager.php` 4.5 `:255-257`). A retry sent by `SendFailedMessageForRetryListener` is a new task with its own next run time. Cron decides when a due task actually runs, so the effective delay is the delay rounded up to the next cron tick.
5. **The user travels in the envelope, never on the task.** The stamp carries `int|string|null` (FW-008, FW-020). An `int` above zero and a decimal string that matches `^[1-9][0-9]*$` are accepted and cast to `int`; `null` or no stamp names no user. Any other value (an empty or non-decimal string, zero, a negative number) throws `Symfony\Component\Messenger\Exception\InvalidArgumentException` before the task is queued. The transport queues every task without a user (`adhoc_task::set_userid()` is never called): cron deletes a task whose user is missing, suspended or `nologin` before it runs it (`cron.php` 4.5 `:479-503`), which would lose the message without the failure transport. A task queued with a user by 2.0.0-rc.18 or earlier keeps that behaviour until it runs: cron cancels it when its user is no longer active. The Worker's middleware of item 17 checks the user instead.
5b. **Who is the current user: `MoodleUserContext`.** The adapter's `UserContextResolverInterface` (`@api`) never names the site's system work as a user, so no message runs with the administrator's privilege by default: during an upgrade (`$CFG->upgraderunning`) it returns null; inside a running task (`\core\task\manager::$runningtask`) it returns the user of an adhoc task that has one, and null otherwise, because cron runs a task without a user as the cron user, which is the administrator; in any other CLI script it returns null, and a script that acts for a user stamps that user itself; while an administrator is logged in as another user (`\core\session\manager::is_loggedinas()`) it throws `Middag\Moodle\Exception\LoginAsDispatchException` (`@api`): the message would run later as the user logged in as, with a full session and without the course limit of a login-as. Otherwise it returns the id of `$USER`, or null for the empty user and for the guest account (`$CFG->siteguest`), whose work would be refused on receipt. Dispatching asynchronous work under login-as is not supported: the framework's sending middleware asks the resolver on every dispatch to a transport, so the exception refuses the send. An explicit stamp is a decision of the code that dispatches, and only the adhoc transport checks it under login-as: `MoodleAdhocTransport::send()` refuses, with the same exception and before a task is queued, an envelope whose stamp names a user while an administrator is logged in as another user outside a CLI script; a null stamp, or none, is queued, and so is any stamp in a CLI script, where no login-as exists. `MoodleFailureTransport` does not check: it receives only from the Worker's failure listener, which runs while a received envelope is handled (under cron or a CLI tick), and keeps the stamp the envelope was queued with.
6. `queue()` returning `false` throws `Symfony\Component\Messenger\Exception\TransportException`. The transport never drops a message silently.
7. `send()` returns the envelope it was given.
8. **The receive side is the host receiver of FW-008.** `get()` yields only due messages: it claims the next due row of the transport's task class through `\core\task\manager::get_next_adhoc_task($now, false, <task class>)` with `$now` read from `\core\di::get(\core\clock::class)->time()` (`manager.php` 4.5 `:689`, 5.3 `:882`), which takes Moodle's lock on the row, decodes it and yields the envelope with a `TransportMessageIdStamp` holding the task id; it yields nothing when no row is due. Moodle caches up to 1200 candidate rows per process, so a row queued after the first `get()` of a process may wait for the next tick (`manager.php` 4.5 `:693`, 5.3 `:886`). `get()` compares a `UserContextStamp` with `adhoc_task::get_userid()` by the rule of item 12. `ack()` and `reject()` call `\core\task\manager::adhoc_task_complete()`, which deletes the row and releases the lock (`manager.php` 4.5 `:1175-1185`, 5.3 `:1485-1495`). A row that cannot be decoded is rejected by the transport itself, logged at `error` with the transport name and the row id and no payload, and not yielded (FW-008). The transport implements `releaseUnacked(): void` (`@api`): for a claimed row that was neither acked nor rejected, because the retry or the failure send threw, it calls `\core\task\manager::adhoc_task_failed()`, so the row stays in `task_adhoc`, its lock is released and it is due again after Moodle's fail delay. The transport has no destructor, because the container destroys it after Moodle's shutdown handlers have released the lock.
9. **Who consumes in production.** Cron runs `AbstractMessengerAdhocTask::execute()` for a due row, which cron already claimed, and the task drives a one-envelope receiver (items 10 to 14). The transport's own `get()` serves a plugin tick that drains a transport from its own script, and the conformance kit. A tick calls `WorkerFactory::run(['<name>' => $transport], new WorkerRunOptions(stopWhenIdle: true, timeLimit: N))` inside `try` and `releaseUnacked()` in the `finally`; the library ships that wrapper as `MoodleAdhocTransport::drain(WorkerFactory $factory, WorkerRunOptions $options): void`. `drain()` and `FailedMessagesCli::run()` throw `LogicException` when `CLI_SCRIPT` is not true: a web request must not switch the Moodle user, and `\core\cron::setup_user()` refuses a normal request. Both paths take Moodle's lock on the row, so a row never runs under cron and under a tick at once. A tick whose process dies before its `finally` leaves its claimed rows marked as running, out of the queue until Moodle's `cleanup_metadata` task finds them stale (one hour or more after they started), the same as for a cron process that dies. `drain()` also throws `LogicException` when `\core\task\manager::$runningtask` is set: a tick inside a running Moodle task would replace the task Moodle records as running. The library ships no script for a tick.

### The task: `AbstractMessengerAdhocTask`

`Middag\Moodle\Bus\AbstractMessengerAdhocTask` (`abstract`, `@api`) extends `\core\task\adhoc_task` and runs one envelope. A plugin extends it once per queued transport. The plugin's subclass implements one method, `protected static function kernelClass(): string` (`@api`, protected), which returns the plugin's `Kernel::class` (MDL-026): a task is a "system" callback, it reads no request input and is not gated, and it reaches services only through ids tagged `middag.host_entry`. `execute()` is `final` and does this, in order:

10. It reads `middag.worker_factory` through `get()` of the plugin's `Kernel` class that `static::kernelClass()` names. A boot that fails propagates, as `KernelBootException`, before anything was decoded or acked. This is the second case in which the task rethrows, as FW-008 records. The task base writes one `critical` line through `ErrorLogLogger` (MDL-028), built without the container, with the task id and the exception class. Within one process the base kernel remembers the failed boot (FW-016, MDL-026), so later tasks of that plugin rethrow it without booting again and the line is written once per process (`KernelBootException::isRepeat()`). Cron catches the exception per task and reschedules the untouched row with Moodle's fail delay. The bound of item 15 applies: 12 attempts, then the row stops running and Moodle's cleanup deletes it. The message is not delivered in that time, and a failure of the boot of one plugin does not touch the tasks of another plugin, which have their own kernel (MDL-026).
11. It decodes the custom data with `CommandSerializer::class` read through the kernel's `get()`: the serializer the transport encodes with (FW-008), tagged `middag.host_entry` by the `MoodleBootstrap` compiler pass (MDL-026). It never reads `messenger.default_serializer`, because that id is an alias and an alias carries no tags. A decode failure is a row problem, not a handler failure: the task logs it at `error` with the task id, the transport name and the exception class, without the payload (FW-008: a decode failure carries no raw row), and completes. It does not rethrow and it does not run the Worker. This is the host-receiver rule of FW-008, "rejects an undecodable row itself, logs it and does not yield it".
12. It reads the `UserContextStamp` of the envelope with the rule of item 5 and compares it with `adhoc_task::get_userid()`: a task without a user, which is every task this release queues, agrees with any stamp; a task queued with a user by an earlier release agrees only with that user. An id that is not accepted, or that differs from the user of such a task, is a row problem like an undecodable one: the task logs it at `error` with the task id, the transport name and the stamp's type, without the payload, completes, runs no Worker and runs no handler. The task dispatches no event itself.
13. It builds a receiver that yields the envelope once, with a `TransportMessageIdStamp` holding `adhoc_task::get_id()`, and whose `ack()` and `reject()` only mark the envelope as finished; Moodle itself deletes the row when `execute()` returns (`cron.php` 4.5 `:528`).
14. It runs `WorkerFactory::run(['<transport>' => $receiver], new WorkerRunOptions(messageLimit: 1, stopWhenIdle: true))`. The key is the transport name of the custom data, because `SendFailedMessageForRetryListener` and `SendFailedMessageToFailureTransportListener` resolve the sender, the retry strategy and the failure transport by the receiver name. The official listeners are the only retry and failure logic inside the Worker: the task adds none.

Outcomes of the Worker:

| Outcome | What happens | The task |
|---|---|---|
| Handled | `ack()` | completes |
| `RecoverableMessageHandlingException`, or any exception the transport's retry strategy accepts | `SendFailedMessageForRetryListener` sends the envelope again through `MoodleAdhocTransport` with `DelayStamp` and `RedeliveryStamp`: a new adhoc task. The Worker finishes the original | completes |
| `UnrecoverableMessageHandlingException`, alone or inside `HandlerFailedException` | `SendFailedMessageToFailureTransportListener` sends it to `MoodleFailureTransport` (item 27) | completes |
| An exception the strategy refuses, or `max_retries` spent | the same failure path | completes |
| The retry send or the failure send throws | the exception propagates out of the Worker, the original is not acked and not rejected | rethrows, see item 15 |

15. **The task never rethrows from the Worker, except in one case; the boot failure of item 10 is the other.** When the send to the retry transport or to the failure transport throws, the exception is not swallowed. It leaves `WorkerFactory::run()`, the task base logs it at `critical` with the message class and the Moodle task id (the only writer of that line), and rethrows the same exception, so Moodle's own `adhoc_task_failed()` reschedules the original row with its fail delay and the message is delivered again (FW-008). That is the only case inside the Worker in which the Moodle fail delay fires. Moodle bounds that redelivery: a row has 12 attempts by default, a row with none left stays in `task_adhoc` without running, and Moodle's cleanup deletes it after `$CFG->task_adhoc_failed_retention`; the `critical` line of each attempt is the trace an operator acts on. Outside these cases, Moodle's retry never runs and never duplicates Symfony's.
16. The log lines of items 8, 11, 12 and 15 go through the PSR-3 logger of the container (MDL-028, error log), never through `MoodleLogger`.
17. **A message runs as the user of its stamp, or as no user.** The task carries no user (item 5), so cron runs it as the cron user, who is the administrator (`cron.php` 4.5 `:479-508`). `AbstractMessengerAdhocTask` does not switch user itself: the middleware of item 17a does, under cron as on every other Worker. A message with no `UserContextStamp`, or with a null one, runs as the empty user (id 0), which holds only the capabilities of the role for users who are not logged in; the previous user is put back as it was, through `\core\session\manager::set_user()`, in a `finally`. A message that runs as the user already set up, or as the empty user when that is the current one, also gets the previous user back when its handler switched the global user, so the switch does not leak into the rest of the process; a handler should not switch the global user. A `finally` does not run after a fatal error: an inline handler of a `sync://` transport in a web request that runs as no user and dies on a fatal error leaves the session saved with the empty user, and the user logs in again. Nothing gains a privilege. System privilege is never implicit: a handler that needs the administrator's capabilities is dispatched by a user who holds them.
17a. **Every Worker.** The adhoc task under cron, a plugin tick over `get()` and `FailedMessagesCli` run each message as its user through an `@internal` middleware, `MoodleUserContextMiddleware`. It sits between `failed_message_processing_middleware` and `send_message` in the default bus, as FrameworkBundle places its own, and acts only on an envelope that carries `ReceivedStamp`. For a `UserContextStamp` it applies the rule of item 5; when `$USER->id` already equals the stamp it does nothing; with no stamped user it runs the handler as the empty user (item 17). Otherwise it loads the user, calls `\core_user::require_active_user()` and `\core\cron::setup_user($user)`, and restores the previous user in a `finally`. A refused stamp, or a user that is missing or not active, throws `UnrecoverableMessageHandlingException` from inside the handling, so the Worker catches it and the official failure listener keeps the message in the failure transport. A listener on `WorkerMessageReceivedEvent` cannot do this: the Worker dispatches that event before its failure handling, so an exception there leaves `Worker::run()`. The tagging pass of `MoodleBootstrap::configure()` inserts the middleware id into the `messenger.bus.default.middleware` parameter, after `failed_message_processing_middleware` and before `send_message`, before `MessengerPass` reads it: the adapter extension point that FW-008 names.

### The projection: `ScheduledTaskProjection` and `AbstractRecurringCommandTask`

18. `Middag\Moodle\Bus\AbstractRecurringCommandTask` (`abstract`, `@api`) extends `\core\task\scheduled_task`. A plugin subclass implements `get_name()` (a Moodle task name), `public static function commandClass(): string` (`@api`, the command class its schedule dispatches) and `protected static function kernelClass(): string` (`@api`, protected; the plugin's `Kernel::class`). `execute()` is `final`: it reads through that `Kernel` class, finds the single `RecurringCommandDeclaration` of `static::commandClass()` in `RecurringCommandCatalog`, and dispatches `$declaration->createCommand()` on `messenger.bus.default` with an explicit `UserContextStamp(null)`: a recurring command is system work and runs as no user. Routing decides whether the command runs inline or is queued (FW-008). A queued one runs as the empty user under item 17; an inline handler runs while `$USER` is the empty user, not the cron user, who is put back afterwards. The scheduled task runs no Worker, so there is no Symfony retry to duplicate: an exception from an inline handler fails the task and Moodle records the failure (`scheduled_task_failed()`, `manager.php` 4.5 `:1200`, 5.3 `:1510`). When the thrown exception is a `HandlerFailedException` with exactly one nested exception, the task rethrows the nested one, so Moodle's log names the real class.
19. `Middag\Moodle\Bus\ScheduledTaskProjection` (`final readonly`, `@api`) has one method: `public static function row(string $taskClass): array`. It reads the `#[RecurringCommand]` attribute of `$taskClass::commandClass()` by reflection and needs no container and no kernel. It returns the row Moodle reads from `db/tasks.php`: `classname` (the task class), `blocking` 0, `minute`, `hour`, `day`, `month`, `dayofweek`, `disabled` 0. The cron fields map in order: minute, hour, day of month, month, day of week.
20. **`db/tasks.php` is written by hand and boots nothing.** The library writes no `db/*.php` file. Moodle includes the file during install and upgrade, on the scheduled-task admin pages and for every component in one request, so with two plugins on a site the file of each plugin runs in a process that has no reason to build a kernel. The file loads the plugin's Composer autoloader, which is not a kernel, and calls the projection once per task class:

    ```php
    <?php
    // db/tasks.php
    defined('MOODLE_INTERNAL') || die();

    // A ZIP install ships its own vendor/; a Composer install at the Moodle root does not.
    if (is_file(__DIR__ . '/../vendor/autoload.php')) {
        require_once(__DIR__ . '/../vendor/autoload.php');
    }

    $tasks = [
        \Middag\Moodle\Bus\ScheduledTaskProjection::row(\local_example\task\prune_exports::class),
        \Middag\Moodle\Bus\ScheduledTaskProjection::row(\local_example\task\sync_courses::class),
    ];
    ```

21. **Supported tokens.** Each of the five cron fields accepts only: `*`; `*/n` with `n` greater than zero; an integer in the field's range; a range `a-b`; and a comma-separated list of integers and ranges. Ranges are minute 0 to 59, hour 0 to 23, day of month 1 to 31, month 1 to 12, day of week 0 to 7 (0 and 7 are Sunday). Moodle's evaluator takes the same tokens (`scheduled_task.php:420-500`, bounds `:35-59`, Sunday as 0 and 7 `:398-409`, identical on 4.5 and 5.3).
22. **Everything else throws when the container is compiled and when the row is built.** The rules live in one `@internal` class, `RecurringCommandRules`, that the compile check and `row()` both call over the `#[RecurringCommand]` attribute. They throw `MoodleConfigurationException`, naming the command class, the field and the token, and listing the supported tokens of item 21, for:
    - an expression with a seconds field (six fields);
    - `@every`, `#hash` and `@macro` forms (`#daily`, `@hourly`) and any other token outside item 21, including month and day names, `?`, `L`, `W` and `#n`;
    - a value outside the field's range, and `*/0`;
    - an `every:` interval that item 22a cannot project, naming the interval and the reason, and listing the supported intervals: Moodle fires on clock fields, not on an interval from the last run, so a row cannot say "every 90 minutes";
    - a declaration with `from` or `until`: Moodle has no start or end date for a scheduled task;
    - a declaration with a `timezone`: Moodle evaluates the fields in the server time zone;
    - a declaration with a `jitter`: a row of fixed fields cannot randomise a firing;
    - a declaration with `transports`: on Moodle routing decides (`#[AsMessage]`), and a redispatch list has no place in a task row;
    - a command class with no `#[RecurringCommand]` attribute, or with more than one: Moodle keys a scheduled task row by its class name, so one task class carries exactly one schedule.

    A `schedule` name other than `default` is accepted and ignored: Moodle has one scheduler.
22a. **An exact `every:` interval is projected onto the clock fields.** When the interval divides the clock evenly, the row fires at exactly that interval, counted from midnight in the server time zone: a number of minutes that divides 60 is `*/n * * * *` (`* * * * *` for one minute); a number of hours that divides 24 is `0 */n * * *` (`0 * * * *` for one hour); one day is `0 0 * * *`; one week is `0 0 * * 0`. The interval is read in three forms: seconds (an integer or a string of digits), an ISO 8601 duration of weeks, or of days, hours, minutes and seconds (`PT15M`, `P1D`, `P1W`), and `<n> <unit>` with unit `second`, `minute`, `hour`, `day` or `week` (plural accepted, case ignored). Anything else is refused by item 22: an interval that is not whole minutes, that does not divide an hour or a day and is not a day or a week (90 minutes, 5 hours, 2 days), zero, and forms without a fixed length (months, years, weekday names, relative dates), which `RecurringMessage::every()` would accept.
23. **The compile checks it first.** The checking pass that `MoodleBootstrap::configure()` adds at priority 5 (MDL-026) runs the rules of items 21 and 22 over every command class that carries `middag.recurring_command`, so an expression Moodle cannot express fails the cold build, in development and in CI, before any install. `ScheduledTaskProjection::row()` applies the same rules to the attribute and is the second guard. Both read the attribute, so both see `transports`, which the catalog's declaration does not carry.
24. A plugin that reaches install or upgrade with a refused declaration fails after Moodle stored the new version, so the fix needs a new version bump. The compile-time check and the boilerplate's catalog test (item 25) exist so that this never reaches a site. A declaration the projection refuses is never dropped and never reaches Moodle as a row that would never fire.
25. Moodle reads `db/tasks.php` at install and upgrade, so a changed schedule ships with a plugin version bump. A command declared with `#[RecurringCommand]` and absent from `db/tasks.php` never runs on Moodle; the plugin's test suite compares `RecurringCommandCatalog::all()` with the rows (the Moodle boilerplate ships that test).
26. A container that holds a `scheduler.task` tag (`#[AsCronTask]`, `#[AsPeriodicTask]`) fails at boot on Moodle, as FW-008 requires: no process consumes `scheduler_<name>` there. The checking pass of `MoodleBootstrap::configure()` fails the compile.

### The failure transport: `MoodleFailureTransport`

FW-008 asks the host adapter to register a durable failure transport that implements `ListableReceiverInterface`, so that `messenger:failed:*` can read it, and to name it in `MessengerOptions::$failureTransport`. A library cannot ship an `install.xml`, so the table belongs to the consumer and the library ships the class over it.

27. `Middag\Moodle\Bus\MoodleFailureTransport` (`final`, `@api`) implements Symfony's `TransportInterface` and `ListableReceiverInterface`. Its constructor takes the table name without the Moodle prefix and a `SerializerInterface` (default `CommandSerializer`); the constant `MoodleFailureTransport::NAME` is `'failed'`. It is `@api` for the constant `NAME`.
    - `send()` inserts one row: the encoded `body` and the JSON of the header map in `headers`, the original receiver name from `SentToFailureTransportStamp::getOriginalReceiverName()` in `transport`, the Moodle clock time in `timecreated`, and in `availableat` that time plus the envelope's `DelayStamp` in whole seconds, rounded up (the rounding of `MoodleAdhocTransport`, so a positive delay never makes a row available in the second it was written). It returns the envelope with a `TransportMessageIdStamp` that holds the row id. A failed insert throws `Symfony\Component\Messenger\Exception\TransportException`.
    - **Availability, as Symfony's Doctrine transport.** A row is available when `availableat` is at or before the Moodle clock time. `get()` yields one available row, the one with the lowest `availableat` and then the lowest id (Doctrine orders `get()` by `available_at`), with its `TransportMessageIdStamp`; `ack()` and `reject()` delete the row. `all(?int $limit = null)` lists the available rows in id order (Doctrine's `findAll()` reads the same available rows). `find(mixed $id)` returns the row with that id whether it is available or not, or `null`, as Doctrine's `find()` does, so `messenger:failed:retry <id>` and `messenger:failed:remove <id>` reach a message that waits for its delay. Without availability, a message that fails again under `messenger:failed:retry` is sent back to this transport with its retry `DelayStamp` and readable again at once: `retry --force` without ids reads `all(1)` until it is empty, so it ran the handler 1 + `max_retries` times in a row without waiting for any delay, and once the retries were spent the message left the table. With availability, a row that waits for its delay is not seen by `messenger:failed:show` without an id, by `messenger:failed:retry` without ids or by `messenger:failed:remove --all`, as with Doctrine. A read the table refuses (a table without `availableat`) throws `TransportException` that names the table and the column.
    - A row that cannot be decoded is skipped by `get()` and `all()`, and `find()` answers `null` for it. The transport logs it at `error` with the transport name and the row id and no payload, through the container logger (item 16).
    - The class reads Moodle's `$DB` at call time and holds no connection.
28. **The table is the consumer's.** The consumer creates it in its own `db/install.xml`, edited with Moodle's XMLDB editor, and changes it later in its own `db/upgrade.php`; the table name is the one it passes to the `MoodleBootstrap` constructor. The library ships no `install.xml` and no upgrade step. The definition the consumer copies, with `local_example_failed` as the example name:

    ```xml
    <TABLE NAME="local_example_failed" COMMENT="Messages the Messenger worker could not deliver">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="body" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="headers" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="transport" TYPE="char" LENGTH="100" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="timecreated" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="availableat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="timecreated" UNIQUE="false" FIELDS="timecreated"/>
        <INDEX NAME="availableat" UNIQUE="false" FIELDS="availableat"/>
      </INDEXES>
    </TABLE>
    ```

29. **Registration.** `MoodleFailureTransportFactory` (`@internal`) builds `MoodleFailureTransport` from the DSN `moodle-failed://default` and the table name that the consumer passed to the `MoodleBootstrap` constructor (MDL-026); the DSN carries no table, so the factory uses that one table. The consumer declares that transport in `MessengerOptions::$transports` and names it in `failureTransport: MoodleFailureTransport::NAME`, so the framework configurator registers `messenger.transport.failed` tagged `messenger.receiver` and puts it in the failure transports locator, and the framework's `MessageRoutingPass` sees it as a receiver.
30. **Running the failed-message commands.** The library ships `Middag\Moodle\Bus\FailedMessagesCli` (`final`, `@api`): `run(string $kernelClass, array $argv, ?OutputInterface $output = null): int` builds a Symfony Console application with `messenger:failed:show`, `messenger:failed:retry` and `messenger:failed:remove` over the plugin's container and reads only ids tagged `middag.host_entry`. The framework defines the three commands with Symfony's own classes (`FailedMessagesShowCommand`, `FailedMessagesRetryCommand`, `FailedMessagesRemoveCommand`) under the ids `console.command.messenger_failed_messages_show`, `console.command.messenger_failed_messages_retry` and `console.command.messenger_failed_messages_remove`; the tagging pass of `MoodleBootstrap::configure()` gives them the failure transport and tags them `middag.host_entry`; the Worker runs under the middleware of item 17a. `$output` defaults to the console of the script and exists for a wrapper or a test that captures it. A plugin's `cli/failed_messages.php` defines `CLI_SCRIPT` and calls `FailedMessagesCli::run(\local_example\Kernel::class, $argv)`. The library ships no script of its own. The library requires `symfony/console`.
31. **Who cleans the table.** A row leaves the table when its failed message is retried or removed through `FailedMessagesCli`: `ack()` and `reject()` delete the row. The library runs no retention; a consumer that wants one writes its own scheduled task over `timecreated`. Uninstall drops the table with the plugin's other tables, because Moodle drops every table of the plugin's `install.xml`.
31a. **A table created before `availableat`.** A table declared from an earlier copy of item 28 has no `availableat` column, and the transport cannot read it. The consumer adds the column and its index in its own `db/upgrade.php`, in a step of the plugin version that ships this library version. Rows already kept get the default `0` and are available at once:

    ```php
    if ($oldversion < 2026120800) {
        $table = new xmldb_table('local_example_failed');
        $field = new xmldb_field('availableat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat']);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026120800, 'local', 'example');
    }
    ```
32. **Boot fails loudly without it.** The tagging pass of `MoodleBootstrap::configure()` fails the compile with a `MoodleConfigurationException` that names the missing table (the `$failureTable` argument and the table of the `db/install.xml`), the transports and the XMLDB snippet of item 28 when a transport with the DSN `moodle-adhoc://` is declared and either no failure table was passed or no transport with the DSN `moodle-failed://` is declared. The framework's `MessageRoutingPass` fails the compile for a transport with no failure transport (FW-008). A container with no `moodle-adhoc://` transport needs no failure table.

## Symfony reference

Versions: 7.4 is `symfony/messenger` and `symfony/doctrine-messenger` v7.4.24 with `symfony/scheduler` v7.4.24; 8.1 is `symfony/messenger`, `symfony/doctrine-messenger` and `symfony/scheduler` v8.1.12. Paths are relative to the package.

| Behaviour used | Package path | 7.4 | 8.1 |
|---|---|---|---|
| `SenderInterface::send()` | messenger `Transport/Sender/SenderInterface.php` | :32 | :32 |
| `ReceiverInterface::get()`, `ack()`, `reject()` | messenger `Transport/Receiver/ReceiverInterface.php` | :46, :53, :60 | :48, :55, :62 |
| `Worker::run()`, `Worker::stop()` | messenger `Worker.php` | :85, :399 | :97, :419 |
| Failure event dispatched; an exception from a listener leaves the Worker before ack or reject | messenger `Worker.php` | :280, :282 | :290, :292 |
| Retry: ack when `willRetry()`, reject otherwise (a one-envelope receiver ends the same way for both) | messenger `Worker.php` | :288-291 | :298-301 |
| Retry listener: strategy lookup, `DelayStamp` and `RedeliveryStamp`, send through the sender of the receiver name | messenger `EventListener/SendFailedMessageForRetryListener.php` | :47, :72, :75 | :47, :72, :75 |
| Retry listener: nested and direct `UnrecoverableExceptionInterface` is not retried | same | :125, :132, :142 | :125, :132, :142 |
| Failure listener: returns when no failure sender for the receiver name; sends otherwise | messenger `EventListener/SendFailedMessageToFailureTransportListener.php` | :37, :43, :72 | :37, :43, :72 |
| `UnrecoverableMessageHandlingException` | messenger `Exception/UnrecoverableMessageHandlingException.php` | :19 | :19 |
| `DelayStamp` (milliseconds), `RedeliveryStamp` | messenger `Stamp/DelayStamp.php`, `Stamp/RedeliveryStamp.php` | :17, :19 | :19, :20 |
| Strategy: `isRetryable()`, `getWaitingTime()` | messenger `Retry/MultiplierRetryStrategy.php` | :69, :79 | :69, :79 |
| A transport is a receiver and a sender | messenger `Transport/TransportInterface.php` | :20 | :20 |
| A transport factory: `createTransport()`, `supports()` | messenger `Transport/TransportFactoryInterface.php` | :28, :30 | :28, :30 |
| A tagged receiver must implement `ReceiverInterface` | messenger `DependencyInjection/MessengerPass.php` | :303-306 | :305-308 |
| The failure transport is listable: `all()`, `find()` | messenger `Transport/Receiver/ListableReceiverInterface.php` | :23, :32, :39 | :23, :32, :39 |
| The original receiver name travels in a stamp | messenger `Stamp/SentToFailureTransportStamp.php` | :19, :26 | :19, :26 |
| The transport's own exceptions | messenger `Exception/TransportException.php`, `Exception/InvalidArgumentException.php` | :17, :17 | :17, :17 |
| The failed-message commands | messenger `Command/FailedMessagesShowCommand.php`, `FailedMessagesRetryCommand.php`, `FailedMessagesRemoveCommand.php` | :30, :42, :28 | :30, :41, :28 |
| The `scheduler.task` tag is read by the schedule pass; `#[AsCronTask]`, `#[AsPeriodicTask]` | scheduler `DependencyInjection/AddScheduleMessengerPass.php`; `Attribute/AsCronTask.php`, `Attribute/AsPeriodicTask.php` | :59; :20, :20 | :59; :20, :20 |
| Decode failure: 7.4 `decode()` throws; 8.1 returns an envelope that wraps the failure | messenger `Transport/Serialization/Serializer.php` | :92-114 | :104-139 |
| Decode failure: 8.1 `wrap()` (absent on 7.4) | messenger `Exception/MessageDecodingFailedException.php` | :17 (class only) | :30 |
| Decode failure: 7.4 rejects the row; 8.1 yields the wrapped envelope | doctrine-messenger `Transport/DoctrineReceiver.php` | :155-156 | :154-159 |
| 8.1 decodes again and throws what it cannot decode | messenger `Middleware/DecodeFailedMessageMiddleware.php` | absent | :30, :37 |

Moodle host facts, 4.5 and 5.3 (paths under the Moodle root; on 5.3 under `public/`):

| Fact | File | 4.5 | 5.3 |
|---|---|---|---|
| Cron runs an adhoc task: user setup, `execute()`, complete or fail | `lib/classes/cron.php` | :461-548 | :462-553 |
| Failure: fail delay 60 s, doubled, capped at 24 h, row rescheduled | `lib/classes/task/manager.php` `adhoc_task_failed()` | :1087-1121 | :1397-1431 |
| A row has 12 attempts by default; a row with none left is not selected; the cleanup deletes it after the retention | `lib/classes/task/adhoc_task.php`; `lib/classes/task/manager.php` | :50; :749, :57, :1772-1776 | :49; :948, :56, :2134-2138 |
| `set_next_run_time()` | `lib/classes/task/task_base.php` | :106 | :106 |
| `get_next_adhoc_task()` caches up to 1200 candidate rows per process | `lib/classes/task/manager.php` | :693 | :886 |
| An upgrade reads the `db/tasks.php` of each updated plugin | `lib/upgradelib.php` `upgrade_component_updated()` | :619 | :619 |
| Cron sets up the user of an adhoc task and refuses an inactive one | `lib/classes/cron.php` `setup_user()`; `lib/classes/user.php` `require_active_user()` | :647; :606 | :653; :639 |
| `setup_user()` refuses a normal request | `lib/classes/cron.php` | :652-654 | :658-660 |
| `queue_adhoc_task()`; due now when no next run time | `lib/classes/task/manager.php` | :244, :255-257 | :302, :331-333 |
| `get_next_adhoc_task()`, `adhoc_task_complete()` | `lib/classes/task/manager.php` | :689, :1175-1185 | :882, :1485-1495 |
| `set_userid()`, `get_userid()` | `lib/classes/task/adhoc_task.php` | :78, :126 | :83, :131 |
| Scheduled task rows read from `db/tasks.php` | `lib/classes/task/manager.php` `load_default_scheduled_tasks_for_component()` | :101-133 | :130-162 |
| A task's default is read again outside install and upgrade | `lib/classes/task/manager.php` `get_default_scheduled_task()`; `lib/classes/task/scheduled_task.php` `has_default_configuration()` | :607-613; :157 | :798; :157 |
| The plugin version is stored before `db/tasks.php` is read | `lib/upgradelib.php` | :734, :619 | :760, :619 |
| Row keyed by canonical class name | `lib/classes/task/manager.php` `get_scheduled_task()`, `get_canonical_class_name()` | :496-505, :1490-1500 | :679-688, :1847-1857 |
| Cron field evaluation, bounds, Sunday as 0 and 7, server time zone, never-run time | `lib/classes/task/scheduled_task.php` | :35-59, :398-409, :420-500, :538, :548 | same lines |
| Scheduled task failure | `lib/classes/task/manager.php` `scheduled_task_failed()` | :1200 | :1510 |

## Deliberate exceptions

| Exception | Reason |
|---|---|
| No Worker loop runs inside a cron task: the receive side in production is one task per envelope. | Moodle's cron owns locking, user setup and the row's life. A loop inside a task would hold a cron slot and bypass `cron.php`. The transport's `get()` takes the same row lock for a plugin's own tick. |
| The effective delay is rounded up to the cron tick. | A due adhoc task runs when cron next picks it; `set_next_run_time()` has second precision and the cron interval is the site's choice. |
| An undecodable row, and a stamp that is not accepted or differs from the task's user, are logged and completed, not sent to the failure transport. | FW-008 defines the host receiver this way, and `CommandSerializer` never keeps a raw row. Symfony 8.1 wraps the failure in an envelope and re-emits it; a Moodle task row is deleted when `execute()` returns, so the log is the only trace and carries no payload. |
| Moodle's own retry runs when the retry or failure send failed, and when the boot failed. | A plumbing failure must not lose the original message. FW-008 records both cases; a boot failure happens before the Worker runs, so nothing was decoded or acked and the untouched row is redelivered within Moodle's bound of 12 attempts, after which the row stops running and Moodle's cleanup deletes it. |
| A message queued for a user that is deleted or suspended before the task runs does not run: it goes to the failure transport, where `FailedMessagesCli` lists it. | The task carries no user, so cron runs it (item 5), and the middleware of item 17a refuses the user as unrecoverable. Before 2026-12-07 cron deleted the row without calling `execute()`, and the message was lost. |
| Moodle bounds the redelivery of a plumbing failure to 12 attempts and a 4-week retention. | The bound is Moodle's row life (`adhoc_task.php`, `manager.php`), which the library does not change; the `critical` log line of each attempt is the trace. |
| The projection refuses an `every:` interval the clock cannot fire at even gaps, `from`, `until`, `timezone`, `jitter`, `transports` and repeated declarations that Symfony's scheduler accepts. | Moodle cron has five clock fields, one time zone and one schedule per task class. A refusal at compile time is the alternative to a task that never fires, or fires at uneven gaps. |
| An exact `every:` interval fires on the clock, counted from midnight in the server time zone (`*/15 * * * *` fires at :00, :15, :30, :45), where Symfony's `RecurringMessage::every()` counts from the moment the schedule starts or from `from`. | Moodle's task row holds clock fields and no start time; the gaps are the same, the first firing is not. |
| The failure table is declared by the consumer; the library ships the class and the XMLDB definition in the record. | A library cannot ship an `install.xml` for a plugin, and Moodle creates tables from the plugin's own file. A compile error for a missing table name is the alternative to a failure listener that silently has nowhere to send. |
| A scheduled task rethrows what an inline handler threw, which an adhoc task does not. | A scheduled task has no Symfony retry in front of it, and Moodle's failure bookkeeping needs the exception. |
| `get()` of the failure transport yields the oldest row only. | It is the behaviour of Symfony's Doctrine receiver; `all()` and `find()` serve the listing. |

## Tests that prove it

All tests live under `tests/` of `middag-io/moodle`. The kit classes are the ones FW-008 and FW-024 ship in `Middag\Framework\Bus\Conformance`.

| Clause | Test | State |
|---|---|---|
| Items 1, 2, 6, 7: the transport implements `TransportInterface`, is built from the DSN by its factory, is registered by the configurator as `messenger.transport.<name>` tagged `messenger.receiver` and reaches the senders, retry and failure locators; it refuses a non-`CommandInterface` message and a `false` from the queue with Messenger's own exceptions | tests/Bus/MoodleAdhocTransportTest (`isATransportBuiltFromTheDsn`, `theConfiguratorTagsItAsReceiver`, `refusesANonCommand`, `aFalseQueueThrowsTransportException`, `aDsnHostThatDiffersFromTheTransportNameThrows`) | coded |
| Item 3: custom data holds `body`, `headers` and `transport`, and only the stamps of the closed list | tests/Bus/MoodleAdhocTransportPayloadTest | coded |
| Item 4: `DelayStamp` sets the next run time (rounded up, zero or less means due now) | tests/Bus/MoodleAdhocTransportDelayTest | coded |
| Item 5: user id accepted as `int` and as a decimal string, refused otherwise, at the transport; the task carries no user and the id travels in the envelope | tests/Bus/MoodleAdhocTransportUserContextTest | coded |
| Item 5: a message of a user suspended between the send and cron does not run and ends in the failure transport | tests/Integration/AdhocTaskInactiveUserTest | coded |
| Item 5b: no user during an upgrade, inside a task without a user and in a CLI script; the user of an adhoc task that has one; login-as refused | tests/Bus/MoodleUserContextTest | coded |
| Item 5b: under login-as the adhoc transport refuses a stamp that names a user and queues nothing; a null stamp or none is queued; in a CLI script a stamped user is queued | tests/Bus/MoodleAdhocTransportUserContextTest | coded |
| Item 5b: the resolver meets the framework's user context kit, with the system clause on an adhoc task without a user, a scheduled task that dispatches directly, an upgrade and a CLI script; the guest account is no user | tests/Bus/MoodleUserContextConformanceTest, tests/Bus/MoodleUserContextScheduledTaskConformanceTest, tests/Bus/MoodleUserContextUpgradeConformanceTest, tests/Bus/MoodleUserContextCliConformanceTest, tests/Bus/MoodleUserContextTest (`theGuestIsNoUser`) | coded |
| Item 8: `get()` claims due rows only through Moodle's task manager with the Moodle clock, `ack()` and `reject()` delete the row, a poison row is rejected and logged without payload, a stamp that differs from the task's user is refused, and `releaseUnacked()` hands an unacked claimed row back with the fail delay; the transport has no destructor | tests/Bus/MoodleAdhocTransportReceiveTest (`getYieldsOnlyDueRows`, `getUsesTheMoodleClock`, `ackAndRejectDeleteTheRow`, `aPoisonRowIsRejectedAndLogged`, `aDifferentUserStampIsRefused`, `anUnackedRowIsHandedBack`, `theTransportHasNoDestructor`) | coded |
| Item 9: a tick calls `releaseUnacked()` in a `finally`, so a tick that throws hands the row back with the fail delay; a tick outside CLI throws | tests/Bus/MoodleAdhocTransportDrainTest (`aTickThatThrowsHandsTheRowBackWithTheFailDelay`, `aTickOutsideCliThrows`) | coded |
| Item 8: the receive side of the queue meets the host receiver contract (drain and exit, a delayed message is not yielded early, retry, failure transport, ack and reject) | tests/Bus/MoodleHostReceiverConformanceTest (extends `HostReceiverConformanceTestCase`) | coded |
| Item 9: a row claimed by a tick is not run by cron and the reverse | tests/Integration/AdhocRowLockTest (aRowClaimedByATickIsNotRunByCron, aRowClaimedByCronIsNotRunByATick) | coded |
| Items 10 and 14: `execute()` takes the kernel, reads the worker factory by id and runs the Worker over one envelope keyed by the transport name | tests/Bus/AbstractMessengerAdhocTaskTest (`executeTakesTheKernelAndRunsTheWorkerOverOneEnvelope`) | coded |
| Item 10: a boot that fails propagates before any decode or ack, the task base logs one `critical` line without the container, and cron reschedules the untouched row within the 12 attempts | tests/Bus/AbstractMessengerAdhocTaskBootFailureTest (`aBootFailureRethrowsBeforeDecoding`, `theCriticalLineNeedsNoContainer`, `aFailedBootIsTriedOncePerProcess`), tests/Integration/AdhocRetryNotDuplicatedTest (`aBootFailureIsBoundedByTheAttempts`) | coded |
| Item 11: the task reads `CommandSerializer::class`, never `messenger.default_serializer` | tests/Bus/AbstractMessengerAdhocTaskTest (`theTaskReadsTheSerializerByItsClassId`) | coded |
| Items 10, 11 and 18, host entries: a boot yields `CommandSerializer::class`, `RecurringCommandCatalog` and `messenger.bus.default` through the kernel's `get()` | tests/Runtime/MessengerHostEntriesTest | coded |
| Item 11: an undecodable row is logged without payload, the Worker does not run, the task does not rethrow | tests/Bus/AbstractMessengerAdhocTaskDecodeFailureTest | coded |
| Item 12: a stamp id that is not accepted or differs from the task's user is logged, runs no handler and no Worker, and the task completes | tests/Bus/AbstractMessengerAdhocTaskUserContextTest | coded |
| Item 13: the receiver yields the envelope once and carries the Moodle task id as `TransportMessageIdStamp` | tests/Bus/OneEnvelopeReceiverTest | coded |
| Outcomes table, retry rows: a recoverable failure queues a new adhoc task with `DelayStamp` and `RedeliveryStamp` and the task completes | tests/Bus/AbstractMessengerAdhocTaskRetryTest | coded |
| Outcomes table, failure rows: unrecoverable, spent retries and refused exceptions end in `MoodleFailureTransport` | tests/Bus/AbstractMessengerAdhocTaskFailureTest | coded |
| Item 15: the retry or failure send failing propagates, nothing is acked, the task base logs at `critical` once and rethrows, and Moodle's fail delay reschedules it; outside that case the task never rethrows | tests/Bus/MoodleAdhocTaskRethrowTest, tests/Bus/MoodleHostTaskFailureSemanticsTest (extends `HostTaskFailureSemanticsConformanceTestCase`) | coded |
| Item 15, end to end on a real cron run: a handler failure that Symfony retries runs once, not twice; a plumbing failure is bounded by the 12 attempts | tests/Integration/AdhocRetryNotDuplicatedTest (`aRetriedFailureRunsOnce`, `aPlumbingFailureIsBoundedByTheAttempts`) | coded |
| Item 16: task log lines reach the container logger, never `MoodleLogger` | tests/Bus/AbstractMessengerAdhocTaskLoggerTest | coded |
| Item 17: the message runs as the Moodle user of its stamp under a real cron run | tests/Integration/AdhocTaskRunsAsUserTest | coded |
| Item 17: a message with no stamp or a null one runs as no user under a real cron run, and its handler does not hold `moodle/site:config` | tests/Integration/AdhocTaskWithoutUserTest | coded |
| Item 17: with no stamped user the middleware runs the handler as the empty user, not the cron user, and puts the previous user back, also when the handler throws | tests/Bus/MoodleUserContextMiddlewareTest (`aReceivedMessageWithNoUserRunsAsTheEmptyUserNotTheCronUser`, `theCronUserIsPutBackWhenAHandlerWithNoUserThrows`) | coded |
| Item 17a: a tick and `FailedMessagesCli` run the message as its user through the middleware, restore the previous user, and keep a refused stamp or an inactive user in the failure transport | tests/Integration/TickRunsAsUserTest (`aTickRunsAsTheMessageUser`, `theUserIsRestoredAfterTheMessage`, `anInactiveUserGoesToTheFailureTransport`, `theMiddlewareSitsBetweenFailedMessageProcessingAndSendMessage`, `failedMessagesCliRetriesAMessageAsItsUser`) | coded |
| Item 18: the recurring task dispatches the declared command with a null user stamp, an inline handler runs as no user and the cron user is put back, routing decides inline or queued, and a handler failure fails the task with the nested exception | tests/Bus/AbstractRecurringCommandTaskTest | coded |
| Items 19 and 20: the row has the seven keys, the cron fields map in order, the row is read from the attribute without a container, and the example `db/tasks.php` loads through Moodle's loader, also where Moodle reads a task's default, with no kernel built | tests/Bus/ScheduledTaskProjectionTest (`theRowHasTheSevenKeys`, `theCronFieldsMapInOrder`, `theRowNeedsNoContainer`, `theExampleFileLoads`, `aDefaultReadOutsideUpgradeBuildsNoKernel`); on a Moodle site, through Moodle's loader, tests/Integration/ProjectedScheduledTaskTest (`theInstalledTaskHasTheScheduleOfTheAttribute`, `aDefaultReadOutsideUpgradeBuildsNoKernel`) and tests/Integration/DbFilesNeverBootTest (MDL-026) | coded |
| Item 21: every supported token builds a row whose next scheduled time Moodle computes | tests/Bus/ScheduledTaskProjectionSupportedTokensTest | coded |
| Item 22: each refused form, including `transports`, `from` and `until`, throws `MoodleConfigurationException` naming the class, the field, the token and the supported list; a schedule name other than `default` is ignored | tests/Bus/ScheduledTaskProjectionRefusalsTest | coded |
| Item 22a: each exact interval, in seconds, ISO 8601 and `<n> <unit>`, becomes the clock fields that fire at even gaps of that interval over two weeks; each inexact interval and each form without a fixed length is refused, naming the class, the interval and the reason | tests/Bus/ScheduledTaskProjectionEveryTest (`anExactIntervalBecomesClockFields`, `anIntervalTheClockCannotSayIsRefusedWithTheReason`, `theRulesProjectTheDeclarationWithoutATask`) | coded |
| Items 23 and 24: the compile fails for an expression or an interval Moodle cannot express, before any install, an exact interval compiles, and the checking pass sees `transports` | tests/Runtime/RecurringCommandCompileCheckTest (`anInexpressibleExpressionFailsTheCompile`, `anInexactIntervalFailsTheCompileWithTheReason`, `anExactIntervalCompiles`, `transportsFailTheCompile`) | coded |
| Item 25: the catalog and the rows of a plugin agree | tests/Bus/RecurringCatalogMatchesTasksFileTest | coded |
| Item 26: a `scheduler.task` tag fails the Moodle compile, through the checking pass | tests/Runtime/SchedulerTaskTagFailsBootTest | coded |
| Item 27: `send()` stores body, the JSON header map, original transport and time and returns the row id as a `TransportMessageIdStamp`; `get()` yields the oldest row; `ack()`, `reject()`, `all()` and `find()` behave as a listable receiver; an undecodable row is skipped and logged without payload | tests/Bus/MoodleFailureTransportTest (`sendStoresTheRow`, `getYieldsTheOldestRow`, `getAckAndRejectDeleteTheRow`, `allAndFindList`, `anUndecodableRowIsSkippedAndLogged`) | coded |
| Item 28: the table comes from the consumer's `db/install.xml` and `db/upgrade.php`, and the XMLDB definition of this record loads in Moodle's XMLDB classes and has the columns the transport reads | tests/Bus/MoodleFailureTableDefinitionTest | coded |
| Item 27: `availableat` is the write time plus the `DelayStamp` rounded up to whole seconds; `get()` and `all()` read only available rows and `get()` orders by availability; `find()` reads a row that waits; a table without the column fails the read with `TransportException`; `messenger:failed:retry --force` over a message whose handler keeps failing runs it once and keeps it, delayed | tests/Bus/MoodleFailureTransportTest (`aDelayedMessageIsAvailableWhenItsDelayIsOver`, `aDelayBelowOneSecondStillWaitsForTheNextSecond`, `getYieldsTheRowThatIsAvailableFirst`, `aTableWithoutTheColumnFailsTheRead`), tests/Bus/FailedMessagesCliTest (`retryOfEveryMessageEndsWhenTheHandlerKeepsFailing`), tests/Integration/FailureTransportAvailabilityTest | coded |
| Item 29: the failure transport is built from the DSN and the table name, registered as `messenger.transport.failed`, and the failure listener resolves it | tests/Runtime/FailureTransportRequiredTest (`theFactoryBuildsTheFailureTransport`, `configureWiresTheFailureTransport`) | coded |
| Item 30: `FailedMessagesCli` runs show, retry and remove over the kernel it receives and reads only host entries, including the three command ids | tests/Bus/FailedMessagesCliTest (`retryHandlesTheMessageAndDeletesTheRow`, `retryRunsAsTheMessageUser`, `showListsTheFailedMessage`, `removeDeletesTheRow`, `theCommandIdsAreHostEntries`) | coded |
| Item 31: `ack()` and `reject()` delete the row; the library ships no retention task | tests/Bus/MoodleFailureTransportTest (`ackAndRejectDeleteTheRow`), tests/Architecture/NoFailureRetentionInTheLibraryTest | coded |
| Item 32: an adhoc transport without a failure table or without a failure transport fails the compile, and the message names the missing table, the transports and the XMLDB snippet; no adhoc transport needs none | tests/Runtime/FailureTransportRequiredTest (`anAdhocTransportWithoutAFailureTableFailsTheCompile`, `theMessageNamesTheTableAndTheXmldbSnippet`, `noAdhocTransportNeedsNoFailureTable`) | coded |

## Consumer impact

- **middag-io/moodle consumers (plugins):**
  - declare each queued transport in `MessengerOptions` with the DSN `moodle-adhoc://<name>`, the `task` option and its retry strategy, and the failure transport with the DSN `moodle-failed://default` and `failureTransport: MoodleFailureTransport::NAME`;
  - declare the failure table in the plugin's own `db/install.xml` (item 28) and pass its name to the `MoodleBootstrap` constructor;
  - one `AbstractMessengerAdhocTask` subclass per queued transport and one `AbstractRecurringCommandTask` subclass per recurring command; each implements `kernelClass()` as `return Kernel::class;` for the plugin's own `Kernel`;
  - `db/tasks.php` is written by hand with `ScheduledTaskProjection::row($taskClass)`, requires the plugin's autoloader and boots nothing; a schedule change bumps the plugin version;
  - a plugin that needs to list, retry or remove failed messages ships `cli/failed_messages.php` over `FailedMessagesCli::run($kernel, $argv)`;
  - a handler that must retry throws `RecoverableMessageHandlingException`, and one that must not throws `UnrecoverableMessageHandlingException`; no handler or task rethrows to get a Moodle retry;
  - a handler runs as the user of the message's `UserContextStamp`, or as no user (id 0) when it has none or a null one, never as the cron user; work that needs a user's capabilities is dispatched with that user's stamp, and a CLI script that acts for a user stamps it itself (items 5b and 17);
  - `MoodleUserContext::getCurrentUserId()` throws `LoginAsDispatchException` under login-as and returns null in a CLI script and inside a task without a user: a caller outside a dispatch must handle both; `MoodleAdhocTransport::send()` refuses a stamp that names a user under login-as;
  - a recurring command uses `cron:` with the tokens of item 21 or an exact `every:` interval of item 22a; any other interval, `from`, `until`, `timezone`, `jitter` and `transports` are refused on Moodle.
- **Moodle boilerplate:**
  - ships one adhoc task, one recurring task, the hand-written `db/tasks.php` of item 20, the failure table of item 28 in its `db/install.xml`, a `cli/failed_messages.php`, the test that compares the catalog with the rows (item 25) and a test that loads its `db/install.xml` and asserts the failure table has the columns of item 28;
  - ships a `HostTaskFailureSemanticsConformanceTestCase` subclass wired to its own adhoc task.
- **Demo's Moodle shell:**
  - queues a message through the same transport, runs it with `admin/cli/adhoc_task.php` and lists a failed one from the failure table with `cli/failed_messages.php`;
  - declares a recurring command with a cron expression and projects it with the same `db/tasks.php`; the standalone and WordPress targets read the same `#[RecurringCommand]` through their own projection.

## Amendments

- **2026-12-07.** Item 22a: an `every:` interval that the clock fires at even gaps (minutes that divide 60, hours that divide 24, one day, one week) is projected onto the five fields; before, every `every:` was refused. `from` and `until`, which only an interval carries, are refused (item 22).
- **2026-12-07.** Items 5, 5b, 12, 17, 17a and 18: a message without a stamped user ran under cron as the cron user, the administrator, so work dispatched from an anonymous route passed every capability check in its handler. It now runs as no user, on every Worker, and a recurring command is dispatched with a null user stamp and runs inline as no user. The task no longer carries the user: a message of a user suspended before cron ran was deleted by cron without the failure transport, and now ends there. `MoodleUserContext` names no user for system work and refuses login-as with `LoginAsDispatchException`. A task queued with a user by an earlier release still agrees only with that user (item 12). The deliberate exception for the inactive user is retired.
