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

## From 2.0.0

Each MAJOR release after `2.0.0` adds an entry here: what changed in the
`@api` surface and what a consumer does about it, with the old and the new
symbol. A change that can be deprecated first is announced in a MINOR, as
[`API-STABILITY.md`](API-STABILITY.md) states.

No entries yet.
