---
name: Feature request
about: Suggest an idea or enhancement for middag-io/moodle
title: "[Feature] "
labels: enhancement
assignees: ""
---

## Problem / motivation

<!-- What problem does this solve? What are you trying to do with Moodle that
the adapter makes hard, awkward, or impossible today? Describe the use case, not
just the desired API. -->

## Proposed solution

<!-- Describe the behavior or API you would like. Sketch classes, contracts, or
example usage if it helps. -->

## Alternatives considered

<!-- Other approaches you weighed and why you ruled them out (workarounds,
code in your own plugin, doing nothing). -->

## Scope check

`middag-io/moodle` is the Moodle host adapter: it binds the contracts of
`middag-io/framework` to Moodle APIs (support classes, settings, forms, cache,
routing, privacy). Generic contracts live in `middag-io/framework`; screen
contracts live in `middag-io/ui`; the behaviour of your application lives in your own plugin.
Please confirm where you believe this feature belongs:

- [ ] This is a Moodle binding of an existing framework contract (this repo).
- [ ] This is a generic contract (`middag-io/framework` or `middag-io/ui`).
- [ ] This is behaviour specific to my own plugin.
- [ ] Not sure — please help me decide.

## Additional context

<!-- Links, prior art, related issues, or anything else that helps us
understand the request. -->
