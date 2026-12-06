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
 * `MoodleSessionStorage` is the only class of the library that names
 * `PhpBridgeSessionStorage`: no other class builds a session storage over
 * Moodle's session.
 *
 * @internal
 */
#[CoversNothing]
final class SessionStorageOwnershipTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function onlyTheMoodleStorageNamesTheBridge(): void
    {
        $names = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bPhpBridgeSessionStorage\b/', self::codeOnly($code)) === 1) {
                $names[] = $path;
            }
        }

        self::assertSame(['src/Http/Session/MoodleSessionStorage.php'], $names);
    }
}
