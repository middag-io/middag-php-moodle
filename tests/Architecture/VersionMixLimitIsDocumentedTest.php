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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The README and the upgrade notes promise what two products on one site
 * need: the same `middag-io/*` versions, the same `symfony/*` minor, and the
 * guard that reports a difference in the status report.
 *
 * @internal
 */
#[CoversNothing]
final class VersionMixLimitIsDocumentedTest extends TestCase
{
    #[Test]
    #[DataProvider('documents')]
    public function theDocumentStatesTheSameVersionConditionAndTheGuard(string $file): void
    {
        $text = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file));

        self::assertStringContainsString('same versions of the `middag-io/*` libraries', $text, $file);
        self::assertMatchesRegularExpression('/same minor of every `symfony\/\*` package.*by minor/', $text, $file);
        self::assertStringContainsString('library version guard', $text, $file);
        self::assertStringContainsString('MoodleLibraryVersionCheck', $text, $file);
        self::assertStringContainsString('status report', $text, $file);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function documents(): iterable
    {
        yield 'README' => ['README.md'];

        yield 'upgrade notes' => ['UPGRADING.md'];
    }
}
