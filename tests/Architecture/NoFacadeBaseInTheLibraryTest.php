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
 * The library ships no facade base: a product's facade base extends the
 * framework's AbstractFacade and declares its own slot.
 *
 * @internal
 */
#[CoversNothing]
final class NoFacadeBaseInTheLibraryTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noLibraryFileDeclaresAFacadeBase(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\b(class|interface)\s+\w*Facade\b|extends\s+\\\?(Middag\\\Framework\\\Kernel\\\Facade\\\)?AbstractFacade\b/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
        self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2) . '/src/Runtime/Facade');
    }
}
