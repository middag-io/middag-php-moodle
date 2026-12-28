<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use Closure;
use core\check\check;
use core\check\result;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Framework\Kernel\Version\LibraryVersionMismatch;
use Middag\Moodle\Logging\ErrorLogLogger;

/**
 * The status check of a plugin's library versions, for Moodle's status report.
 *
 * The plugin returns `new MoodleLibraryVersionCheck(Kernel::class)` from its
 * `<component>_status_checks()` callback. It boots no kernel: it reads the
 * component through `Kernel::component()`, runs the framework's guard over
 * the vendor directory that serves the plugin when the report renders (its
 * own `vendor/` for a ZIP install, the root vendor directory for a Composer
 * install at the Moodle root), after Moodle included
 * the `lib.php` of every plugin that declares the callback, and shows what
 * that check returns. A stored result the check no longer returns is removed:
 * the mismatch is solved or the other plugin is no longer installed.
 *
 * A mismatch is `ERROR`, an `unverifiable` result is `WARNING`. The text
 * escapes every name and version and shows no file path; the name carries the
 * component, so the plugin ships no language string.
 *
 * @api
 */
final class MoodleLibraryVersionCheck extends check
{
    /**
     * @param class-string<Kernel>          $kernelClass the plugin's `Kernel`
     * @param null|Closure(): ?array<mixed> $sets        the registered vendor sets; null reads Composer's loaders
     */
    public function __construct(
        private readonly string $kernelClass,
        private readonly ?Closure $sets = null,
    ) {
        $this->component = $kernelClass::component()->componentName();
    }

    public function get_name(): string
    {
        return 'Library versions of ' . $this->component;
    }

    public function get_result(): result
    {
        $context = $this->kernelClass::component();
        $logger = ErrorLogLogger::filtered();
        $notice = new MoodleLibraryVersionNotice($this->component, $logger);
        $guard = new LibraryVersionGuard($logger, $notice, $this->sets);

        $current = [];

        foreach ($guard->check($this->component, PluginVendorDirectory::of($context->basePath())) as $mismatch) {
            $current[$mismatch->fingerprint()] = MoodleLibraryVersionNotice::record($mismatch);
        }

        // Every framework plugin declares this check, so Moodle included the
        // lib.php, and registered the vendor directory, of each one before the
        // report renders: a stored result the check no longer returns is solved,
        // or its other plugin is gone.
        $notice->forget(array_values(array_diff(array_keys($notice->stored()), array_keys($current))));
        $shown = $current;

        if ($shown === []) {
            return new result(result::OK, s($this->component) . ': every plugin on the site ships the same library versions.');
        }

        $mismatch = false;
        $lines = [];

        foreach ($shown as $record) {
            if ($record['kind'] === LibraryVersionMismatch::KIND_UNVERIFIABLE) {
                $lines[] = sprintf('%s: the library versions could not be compared (%s).', s($record['plugin']), s((string) $record['reason']));

                continue;
            }

            $mismatch = true;
            $lines[] = sprintf(
                '%s ships %s %s, but another plugin on the site ships %s; %s. The fixes of the higher version may not be active.',
                s($record['plugin']),
                s((string) $record['package']),
                s((string) $record['expected']),
                s((string) $record['found']),
                $record['lower_plugin'] === null
                    ? 'a development version has no order'
                    : 'the lower version comes from ' . s($record['lower_plugin']),
            );
        }

        return new result(
            $mismatch ? result::ERROR : result::WARNING,
            $mismatch
                ? s($this->component) . ': plugins on the site ship different library versions.'
                : s($this->component) . ': the library versions could not be compared.',
            '<ul><li>' . implode('</li><li>', $lines) . '</li></ul>',
        );
    }
}
