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
 * only adds exports to it. The one exception is the read of Moodle's clock by
 * the queue transports, which stamps and compares rows with the clock Moodle's
 * task manager uses.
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
            // The one allowed read is the clock of the queue transports (MoodleClock).
            $stripped = $path === 'src/Bus/MoodleClock.php' ? str_replace('di::get(clock::class)', '', self::codeOnly($code)) : self::codeOnly($code);

            if (preg_match('/\\\?core\\\di::(get|get_container|set)\b|di::get\(/', $stripped) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
