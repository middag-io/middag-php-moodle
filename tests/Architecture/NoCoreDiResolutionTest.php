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
 * No file under src/ resolves a service from Moodle's `core\di`: the adapter
 * only adds exports to it.
 *
 * @internal
 */
#[CoversNothing]
final class NoCoreDiResolutionTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noSourceResolvesFromCoreDi(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\\\?core\\\di::(get|get_container|set)\b|di::get\(/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
