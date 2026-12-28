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

use DOMDocument;
use DOMElement;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * A fixture page renders a form through the library's MformRenderer on the
 * served site: Moodle's own formslib builds it, with the session's sesskey,
 * the field's value and the field's error.
 *
 * @internal
 */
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

    /**
     * A person opens the record, changes the title and saves. What was chosen
     * before goes back as it was, though nobody can choose it any more.
     */
    #[Test]
    public function savingAnotherFieldKeepsAChoiceThatIsNotOfferedAnyMore(): void
    {
        $browser = $this->browserAs([]);
        $page = $browser->get('/local/fixtureone/index.php/form/choice');
        self::assertSame(200, $page->status, substr($page->body, 0, 600));

        $sent = self::whatABrowserSends($page->body);
        self::assertSame(['old', 'xl', '11'], [$sent['kind'] ?? null, $sent['size'] ?? null, $sent['student'] ?? null], $page->body);

        $gone = '(' . get_string('notavailable') . ')';
        self::assertMatchesRegularExpression('/>\s*old ' . preg_quote($gone, '/') . '\s*</', $page->body);
        self::assertMatchesRegularExpression('/>\s*Ana &lt;i&gt; ' . preg_quote($gone, '/') . '\s*</', $page->body);
        self::assertStringNotContainsString('fixture/students', $page->body);
        self::assertDoesNotMatchRegularExpression('/scope|school|saved/', self::tagOf($page->body, 'student'));

        $answer = $browser->post('/local/fixtureone/index.php/form/choice', ['title' => 'Corrected'] + $sent)->json();
        self::assertSame([], $answer['errors'] ?? null);
        self::assertEquals(['title' => 'Corrected', 'kind' => 'old', 'size' => 'xl', 'student' => '11'], array_map(strval(...), $answer['values'] ?? []));

        $refused = $browser->post('/local/fixtureone/index.php/form/choice', ['kind' => 'other'] + $sent)->json();
        self::assertSame(['kind'], $refused['errors'] ?? null);
    }

    /**
     * The fields of the page's form as a browser sends them when the person
     * touches nothing: a list with no option chosen sends its first one.
     *
     * @return array<string, string>
     */
    private static function whatABrowserSends(string $html): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        $sent = [];

        foreach ($document->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('type') !== 'radio' || $input->hasAttribute('checked')) {
                $sent[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }

        foreach ($document->getElementsByTagName('select') as $select) {
            $options = iterator_to_array($select->getElementsByTagName('option'), false);
            $chosen = array_values(array_filter($options, static fn (DOMElement $option): bool => $option->hasAttribute('selected')));
            $option = $chosen === [] ? $options[0] ?? null : $chosen[count($chosen) - 1];

            if ($option !== null) {
                $sent[$select->getAttribute('name')] = $option->getAttribute('value');
            }
        }

        return $sent;
    }

    private static function tagOf(string $html, string $name): string
    {
        self::assertSame(1, preg_match('/<select[^>]*name="' . $name . '".*?<\/select>/s', $html, $found), $html);

        return $found[0];
    }
}
