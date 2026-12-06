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
 * `Request::createFromGlobals()` is called by one place only, `Kernel::request()`,
 * which `handle()`, `handleReturning()` and the user callbacks use: the base
 * URL, the scheme and the host and port rules of the Moodle entry apply to
 * every request the adapter builds from the PHP globals.
 *
 * @internal
 */
#[CoversNothing]
final class NoRequestFromGlobalsOutsideTheEntryTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function onlyKernelRequestBuildsARequestFromTheGlobals(): void
    {
        $callers = [];

        foreach (self::sources() as $path => $code) {
            $count = preg_match_all('/\bcreateFromGlobals\s*\(/', self::codeOnly($code));

            if ($count > 0) {
                $callers[$path] = $count;
            }
        }

        self::assertSame(['src/Runtime/Kernel.php' => 1], $callers);
    }

    #[Test]
    public function theOneCallIsInsideKernelRequest(): void
    {
        $code = self::codeOnly(self::sources()['src/Runtime/Kernel.php']);
        $start = (int) strpos($code, 'public static function request(');
        $end = (int) strpos($code, 'public static function dispatch(');

        self::assertGreaterThan($start, $end);
        self::assertSame(1, substr_count(substr($code, $start, $end - $start), 'Request::createFromGlobals()'));
    }

    #[Test]
    public function theEntriesAndTheCallbacksGoThroughKernelRequest(): void
    {
        $code = self::codeOnly(self::sources()['src/Runtime/Kernel.php']);

        self::assertStringContainsString('static::request($baseUrl)', $code);
        self::assertSame(3, substr_count($code, 'static::request('), 'handle(), handleReturning() and the callback request.');
    }
}
