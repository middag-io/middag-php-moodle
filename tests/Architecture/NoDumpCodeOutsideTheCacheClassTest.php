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
 * MoodleContainerCache is the only code that names the dump path, the dump
 * class and the debug flag.
 *
 * @internal
 */
#[CoversNothing]
final class NoDumpCodeOutsideTheCacheClassTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function onlyTheCacheClassDumps(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if ($path === 'src/Runtime/MoodleContainerCache.php') {
                continue;
            }

            if (preg_match('/\b(PhpDumper|ConfigCache|ConfigCacheFactory)\b|localcachedir|debugdeveloper|middag\/container/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame(['src/Runtime/MoodleEnvironmentHint.php'], $hits, 'Only the environment hint reads the developer debug signal, unmapped.');
    }
}
