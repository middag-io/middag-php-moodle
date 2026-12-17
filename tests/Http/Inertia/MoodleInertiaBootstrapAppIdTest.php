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
 * The app id is escaped in both attributes it lands in.
 *
 * @internal
 */
#[CoversClass(MoodleInertiaBootstrap::class)]
final class MoodleInertiaBootstrapAppIdTest extends TestCase
{
    #[Test]
    public function aHostileIdIsEscapedInBothAttributes(): void
    {
        $html = MoodleInertiaBootstrap::mountMarkup('"><script>alert(1)</script>', '', '{}', 'local_example');

        self::assertSame(2, substr_count($html, '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;'));
        self::assertStringContainsString('&quot;', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    #[Test]
    public function aPlainIdIsUnchanged(): void
    {
        $html = MoodleInertiaBootstrap::mountMarkup('middag-app', '', '{}', 'local_example');

        self::assertStringContainsString('<div id="middag-app" class="middag-root" data-middag-scope="local_example"></div>', $html);
        self::assertStringContainsString('data-page="middag-app"', $html);
    }
}
