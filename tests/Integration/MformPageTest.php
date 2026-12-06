<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * A fixture page renders a form through the library's MformRenderer on the
 * served site: Moodle's own formslib builds it, with the session's sesskey,
 * the field's value and the field's error.
 *
 * @internal
 */
#[CoversNothing]
final class MformPageTest extends MoodleSiteTestCase
{
    #[Test]
    public function theRendererBuildsAMoodleFormOnAServedPage(): void
    {
        $browser = $this->browserAs([]);
        $sesskey = $browser->get('/local/fixtureone/index.php/session/read')->json()['sesskey'] ?? null;
        $page = $browser->get('/local/fixtureone/index.php/form');

        self::assertSame(200, $page->status, substr($page->body, 0, 600));
        self::assertMatchesRegularExpression('/<form[^>]+class="[^"]*mform/', $page->body);
        self::assertMatchesRegularExpression('/<input[^>]+name="title"[^>]+value="Draft"|<input[^>]+value="Draft"[^>]+name="title"/', $page->body);
        self::assertStringContainsString('Title is too short.', $page->body);
        self::assertIsString($sesskey);
        self::assertMatchesRegularExpression('/<input name="sesskey" type="hidden" value="' . preg_quote($sesskey, '/') . '"/', $page->body);
    }
}
