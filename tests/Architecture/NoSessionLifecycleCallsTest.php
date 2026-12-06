<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Moodle's session manager owns the session's lifecycle: the library calls
 * none of `session_start()`, `session_write_close()`, `session_regenerate_id()`,
 * `session_destroy()`, `session_set_save_handler()`, and `session_id()` only
 * to read the id, never with an argument.
 *
 * @internal
 */
#[CoversNothing]
final class NoSessionLifecycleCallsTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theLibraryCallsNoSessionLifecycleFunction(): void
    {
        $calls = [];

        foreach (self::sources() as $path => $code) {
            $code = self::codeOnly($code);

            if (preg_match_all('/\b(session_start|session_write_close|session_regenerate_id|session_destroy|session_set_save_handler|session_reset|session_abort)\s*\(/', $code, $matches) > 0) {
                $calls[$path] = $matches[1];
            }

            if (preg_match_all('/\bsession_id\s*\(\s*[^\s)]/', $code, $matches) > 0) {
                $calls[$path][] = 'session_id with an argument';
            }
        }

        self::assertSame([], $calls);
    }
}
