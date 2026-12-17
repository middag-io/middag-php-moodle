<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The mount element carries the plugin scope.
 *
 * The React side reads `data-middag-scope` to scope styles and storage to the
 * plugin that owns the context (contract in middag-io/middag-react#252), and
 * `middag-root` is the class it mounts on. Both are asserted on the rendered
 * markup, not on a field.
 *
 * @internal
 */
#[CoversClass(MoodleInertiaBootstrap::class)]
final class MoodleInertiaBootstrapScopeTest extends TestCase
{
    #[Test]
    public function theMountElementCarriesTheComponentOfTheContext(): void
    {
        $html = MoodleInertiaBootstrap::mountMarkup('app', '', '{}', 'mod_example');

        self::assertStringContainsString(
            '<div id="app" class="middag-root" data-middag-scope="mod_example"></div>',
            $html,
        );
    }

    #[Test]
    public function eachPluginGetsItsOwnScope(): void
    {
        foreach (['local_middag', 'mod_quiz', 'block_example'] as $component) {
            self::assertStringContainsString(
                'data-middag-scope="' . $component . '"',
                MoodleInertiaBootstrap::mountMarkup('app', '', '{}', $component),
            );
        }
    }

    #[Test]
    public function theScopeIsEscapedLikeTheId(): void
    {
        $html = MoodleInertiaBootstrap::mountMarkup('app', '', '{}', '"><script>alert(1)</script>');

        self::assertStringContainsString('data-middag-scope="&quot;&gt;&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    #[Test]
    public function theScopeSitsOnTheMountElementNotOnThePageDataElement(): void
    {
        $html = MoodleInertiaBootstrap::mountMarkup('app', '', '{}', 'local_example');

        self::assertSame(1, substr_count($html, 'data-middag-scope='));
        self::assertMatchesRegularExpression(
            '~<div id="app" class="middag-root" data-middag-scope="local_example"></div>\s*<script type="application/json" data-page="app">~',
            $html,
        );
    }
}
