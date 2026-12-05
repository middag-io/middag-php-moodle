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
 * The container dump is never written under the plugin directory, dirroot
 * or the shared cache directory.
 *
 * @internal
 */
#[CoversNothing]
final class NoDumpInPluginDirectoryTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function theCacheClassNamesOnlyTheLocalCacheDirectory(): void
    {
        $code = self::codeOnly(self::sources()['src/Runtime/MoodleContainerCache.php']);

        self::assertStringContainsString('localcachedir', $code);
        self::assertDoesNotMatchRegularExpression('/->(cachedir|dirroot|dataroot)\b|get_component_directory\([^)]*\)\s*\.\s*[\'"]\/(?!version\.php)/', $code);
    }
}
