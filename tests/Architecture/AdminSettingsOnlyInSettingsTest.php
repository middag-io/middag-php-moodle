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
 * Moodle's `admin_setting_*` objects are built only under `src/Settings/`:
 * the typed settings and their resolver are the one way a product declares
 * an admin setting through this library.
 *
 * @internal
 */
#[CoversNothing]
final class AdminSettingsOnlyInSettingsTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noAdminSettingIsBuiltOutsideSettings(): void
    {
        $builders = [];

        foreach (self::sources() as $path => $code) {
            if (str_starts_with($path, 'src/Settings/')) {
                continue;
            }

            if (preg_match('/new\s+\\\?admin_setting\w*|admin_setting\w*::class/i', self::codeOnly($code)) === 1) {
                $builders[] = $path;
            }
        }

        self::assertSame([], $builders);
    }

    #[Test]
    public function theRuleSeesAnAdminSettingBuiltElsewhere(): void
    {
        self::assertMatchesRegularExpression('/new\s+\\\?admin_setting\w*|admin_setting\w*::class/i', self::codeOnly('<?php $s = new \admin_setting_configtext("a", "b", "c", "");'));
        self::assertDoesNotMatchRegularExpression('/new\s+\\\?admin_setting\w*|admin_setting\w*::class/i', self::codeOnly('<?php // new admin_setting_configtext'));
    }
}
