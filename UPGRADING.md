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

## From 2.0.0

Each MAJOR release after `2.0.0` adds an entry here: what changed in the
`@api` surface and what a consumer does about it, with the old and the new
symbol. A change that can be deprecated first is announced in a MINOR, as
[`API-STABILITY.md`](API-STABILITY.md) states.

No entries yet.
