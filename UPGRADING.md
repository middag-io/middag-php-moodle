# Upgrading

Support starts at `2.0.0`, the first supported release of
`middag-io/moodle`.

The [`CHANGELOG`](CHANGELOG.md) and the "Consumer impact" section of each
[release](https://github.com/middag-io/middag-php-moodle/releases) record what
changed in each release. They are history, not an upgrade guide.

## Before any upgrade

Every framework-based product on a site ships the same versions of the
`middag-io/*` libraries and the same minor of every `symfony/*` package
(compared by minor, `X.Y`): upgrade them together. The library version guard
checks this at each product's first boot and the plugin's
`MoodleLibraryVersionCheck` shows a difference in Moodle's status report.

## From 2.0.0

Each MAJOR release after `2.0.0` adds an entry here: what changed in the
`@api` surface and what a consumer does about it, with the old and the new
symbol. A change that can be deprecated first is announced in a MINOR, as
[`API-STABILITY.md`](API-STABILITY.md) states.

No entries yet.
