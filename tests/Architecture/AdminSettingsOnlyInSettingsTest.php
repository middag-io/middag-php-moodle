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

use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Moodle's `admin_setting_*` objects are built only under `src/Settings/`:
 * the typed settings and their resolver are the one way a product declares
 * an admin setting through this library. The rule reads tokens, so an alias
 * (`use admin_setting_configtext as Text;`) or a `::class` reference is seen.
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
            if (!str_starts_with($path, 'src/Settings/') && $this->buildsAnAdminSetting($code)) {
                $builders[] = $path;
            }
        }

        self::assertSame([], $builders);
    }

    #[Test]
    public function theRuleSeesEveryFormOfAnAdminSetting(): void
    {
        self::assertTrue($this->buildsAnAdminSetting('<?php $s = new \admin_setting_configtext("a", "b", "c", "");'));
        self::assertTrue($this->buildsAnAdminSetting('<?php use admin_setting_configtext as Text; $s = new Text("a", "b", "c", "");'));
        self::assertTrue($this->buildsAnAdminSetting('<?php use admin_setting_configtext; $c = admin_setting_configtext::class;'));
        self::assertFalse($this->buildsAnAdminSetting('<?php // new admin_setting_configtext'));
        self::assertFalse($this->buildsAnAdminSetting('<?php $s = "admin_setting_configtext";'));
    }

    private function buildsAnAdminSetting(string $code): bool
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $aliases = [];

        // `use X as Y;` and `use X;` at file level: Y (or X) names an admin setting.
        foreach ($tokens as $i => $token) {
            if (!$token->is(T_USE) || !isset($tokens[$i + 1])) {
                continue;
            }

            $name = ltrim($tokens[$i + 1]->text, '\\');

            if (!$this->isAdminSetting($name)) {
                continue;
            }

            $alias = isset($tokens[$i + 2], $tokens[$i + 3]) && $tokens[$i + 2]->is(T_AS) ? $tokens[$i + 3]->text : $name;
            $aliases[strtolower($alias)] = true;
        }

        foreach ($tokens as $i => $token) {
            if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $name = ltrim($token->text, '\\');
            $named = $this->isAdminSetting($name) || isset($aliases[strtolower($name)]);
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;

            if ($named && ($previous?->is(T_NEW) || $next?->is(T_DOUBLE_COLON))) {
                return true;
            }
        }

        return false;
    }

    private function isAdminSetting(string $name): bool
    {
        return str_starts_with(strtolower($name), 'admin_setting');
    }
}
