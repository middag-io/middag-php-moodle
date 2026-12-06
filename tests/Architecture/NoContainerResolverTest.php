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
 * No resolver reads a controller or an action argument from the container by
 * id: controllers come from the framework's locator and arguments from its
 * argument resolver.
 *
 * @internal
 */
#[CoversNothing]
final class NoContainerResolverTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theLibraryShipsNoContainerResolver(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bContainerResolver\b/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
