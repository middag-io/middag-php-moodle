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
 * The library ships no concrete facade: each product declares its own.
 *
 * @internal
 */
#[CoversNothing]
final class NoConcreteFacadeTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noLibraryClassIsAFacade(): void
    {
        $facades = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bextends\s+[\\\\\w]*Facade\b|\bimplements\s[^{]*\bFacadeInterface\b|getFacadeAccessor\(/', self::codeOnly($code)) === 1) {
                $facades[] = $path;
            }
        }

        self::assertSame([], $facades);
    }
}
