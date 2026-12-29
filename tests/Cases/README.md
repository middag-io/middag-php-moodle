# The cases of middag-io/test-cases, inside Moodle

[`middag-io/test-cases`](https://github.com/middag-io/tests-middag-cases) says in
JSON what a library has to do, with no code. This folder runs them against this
library inside a real Moodle: its pages by the web server, its queue and its
schedules by the cron of Moodle, and its commands by the command line.

What runs a case, compares it and says what is known not to pass is in the tests of
`middag-io/framework`, and the README of its `tests/Cases` explains the lists. Here
is only what is of Moodle.

## Run

Docker with Compose. Nothing is published on a port of the machine.

```bash
composer require --dev "sentry/sentry:^4.0"              # only for the cases: see below
composer reinstall middag-io/framework --prefer-source   # its archive has no tests/

site="tests/Cases/Host/site/site.sh 5.3 mysqli"          # 4.5 or 5.3; pgsql, mysqli or mariadb
$site                                                    # starts it, and installs the plugin of the cases
$site composer test:cases                                # every set
$site composer test:cases -- --testsuite queue           # one set
$site composer test:cases:break -- queue                 # breaks the library on purpose, and says which cases notice
$site down
```

The set `signal` uses `sentry/sentry`. It is not in `composer.json`, so do not commit
that line: it brings its own `guzzlehttp/psr7`, and the router of Moodle, which the
integration suite asks, loads another version of it in the same process.

The plugin is copied into the site when it starts: after a change in `Host/plugin`
or in `Host/cachestore`, take the site down and start it again. The library and the
tests are read from this checkout.

`test:cases:break` works on a copy of the library, and the plugin points to it
meanwhile, so nothing else can use that site at the same time.

## What is in a folder

| File | What it is |
|---|---|
| `<Set>/<Set>CasesTest.php` | The test of the set, and the lists of what does not pass and of what does not run here. |
| `<Set>/<Set>Adapter.php` | Only where Moodle answers in another way. The other sets use the adapter of the framework. |
| `<Set>/App` | Only where the application is another one in Moodle. The other sets use the one of the framework. |
| `<Set>/breaks.php` | The changes of `test:cases:break`, all in `src/`. A set with no code of this library has none. |
| `Host/Composition.php` | Builds the plugin with the bootstrap of the library, in the order that the library asks of any plugin. |
| `Host/SiteProcess.php` | A process of the site, such as its cron, at the hour of the case. |
| `Host/plugin`, `Host/cachestore` | `local_cases`, the plugin of the cases, and a store of the cache that a test can take down. |
| `Host/site` | The containers of the site. |

`self::ofTheFramework()` takes what the test of the framework says of a case, where
the answer is of the same code with a host or with none. `elsewhere()` has what
Moodle or the browser answers, or what the library does not promise in Moodle.
`EverySetIsReadTest` names the sets that are not here, and compares every list and
every break with the package and with `src/`.

An hour of Moodle is not an hour of a case. Moodle looks for a lost worker after one
hour, and the cases count seconds, so the queue puts the clock of the site ahead when
a worker is lost: see `Queue/QueueAdapter.php`.
