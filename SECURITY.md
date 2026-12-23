# Security Policy

## Supported versions

Support starts at `2.0.0`. `middag-io/moodle` is part of the `middag-php-*` version family ([Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility)). Security fixes go to the latest MINOR of the current MAJOR. When the next MAJOR ships, the last MINOR of the previous MAJOR receives critical and high severity security fixes for 6 months, or until the end of life of the PHP or host version that motivated the new MAJOR, whichever comes first.

## What the library does not defend against

[Security guarantees](API-STABILITY.md#security-guarantees) is the complete list of what the library guarantees, with the test of each one. This section promises nothing more. The library does not defend against:

- **Other code on the same site.** Plugins run in one PHP process with one database. Another plugin can read this plugin's tables, queue rows and files.
- **A site administrator, or anyone with access to the server or the database.**
- **SQL the plugin writes.** Values go as placeholders, but the identifiers in that SQL are the plugin's to check.
- **A route the plugin makes public, or a capability it declares too wide.** The library applies the access the plugin declares and does not judge it.
- **Personal data or secrets in a queued message.** The queue and the failure table keep the content as it was sent.
- **A message that runs twice.** Delivery is [at least once](API-STABILITY.md#behaviour), and the handler deals with the repetition.
- **What belongs to Moodle or to the web server.** This includes the session cookie, rate limiting, trusted proxies, browser protection headers, uploaded files and the password policy.

## Reporting a vulnerability

Do not open public issues, pull requests or discussions for security problems.

Report privately through either:

- GitHub private vulnerability reporting: **Report a vulnerability** under the repository's **Security** tab, or
- email to **security@middag.io**.

Include a description and its impact, steps to reproduce or a proof of concept, and the affected versions.

## What to expect

- **Acknowledgement** within 5 business days.
- **Triage:** we confirm whether the report is accepted and share our plan for a fix. There is no fixed deadline for the fix.
- **Coordinated disclosure:** please keep the report confidential until a fix is released.
- **Credit:** we credit reporters who want it once the issue is resolved.
