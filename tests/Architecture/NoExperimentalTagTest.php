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
 * The `@experimental` tier is retired (API-STABILITY.md): every type is
 * `@api` or `@internal`, so no file in src/ carries the tag, on a type or
 * on a member.
 *
 * @internal
 */
#[CoversNothing]
final class NoExperimentalTagTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noFileInSrcCarriesTheExperimentalTag(): void
    {
        $offenders = [];

        foreach (self::sources() as $path => $code) {
            foreach (explode("\n", $code) as $number => $line) {
                if (preg_match('/@experimental\b/', $line) === 1) {
                    $offenders[] = $path . ':' . ($number + 1);
                }
            }
        }

        self::assertNotSame([], self::sources(), 'no file found in src/: the scan is broken');
        self::assertSame([], $offenders, 'the @experimental tier is retired: tag the type @api or @internal');
    }
}
