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

use Middag\Moodle\Runtime\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The library ships no composition root and no product Kernel; only the base
 * kernel creates an instance, of `static::class`.
 *
 * @internal
 */
#[CoversNothing]
final class NoCompositionRootInLibraryTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theLibraryShipsNoProductKernel(): void
    {
        $products = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bextends\s+\\\?(Middag\\\Moodle\\\Runtime\\\)?Kernel\b/', self::codeOnly($code)) === 1) {
                $products[] = $path;
            }
        }

        self::assertSame([], $products);
        self::assertTrue((new ReflectionClass(Kernel::class))->isAbstract());
    }

    #[Test]
    public function onlyTheBaseKernelCreatesAnInstance(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/new\s+\\\?(\w+\\\)*\w*Kernel\s*\(/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
        self::assertSame(1, preg_match_all('/new\s+static\s*\(/', self::codeOnly(self::sources()['src/Runtime/Kernel.php'])));
    }

    #[Test]
    public function noLibraryClassNamesABuilderOrAPlugin(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\b(MoodleComposition|exportToMoodleDi)\b|[\'"]local_(?!example)[a-z]+[\'"]/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
