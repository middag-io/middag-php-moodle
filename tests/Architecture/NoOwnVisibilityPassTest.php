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
 * The library ships no visibility pass: only the framework's
 * HostVisibilityPass makes a service public, from the `middag.host_entry`
 * tag and the facade accessors.
 *
 * @internal
 */
#[CoversNothing]
final class NoOwnVisibilityPassTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theLibraryShipsNoVisibilityPass(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/class\s+\w*Visibility\w*Pass\b|HostVisibilityPass\(\)/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }

    #[Test]
    public function noLibraryCompilerPassChangesVisibility(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            $code = self::codeOnly($code);

            if (preg_match('/\bCompilerPassInterface\b/', $code) === 1 && preg_match('/setPublic|setPrivate/', $code) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
