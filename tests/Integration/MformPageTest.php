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

use context_user;
use DOMDocument;
use DOMElement;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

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
        self::assertStringContainsString('name="_qf__middag_form"', $page->body);
        self::assertStringNotContainsString('MformRenderer', $page->body);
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

        self::assertStringContainsString('Title of the record', $page->body, 'the label is the text of the language');
        self::assertMatchesRegularExpression('/<label[^>]*>\s*' . preg_quote(get_string('course'), '/') . '\s*</', $page->body);
        self::assertStringNotContainsString('form.title', $page->body);

        $sent = self::whatABrowserSends($page->body);
        self::assertSame(['old', ['x', 'gone'], 'xl', '11'], [$sent['kind'] ?? null, $sent['tags'] ?? null, $sent['size'] ?? null, $sent['student'] ?? null], $page->body);

        $gone = '(' . get_string('notavailable') . ')';
        self::assertMatchesRegularExpression('/>\s*old ' . preg_quote($gone, '/') . '\s*</', $page->body);
        self::assertMatchesRegularExpression('/>\s*Ana &lt;i&gt; ' . preg_quote($gone, '/') . '\s*</', $page->body);
        self::assertStringNotContainsString('fixture/students', $page->body);
        self::assertDoesNotMatchRegularExpression('/scope|school|saved/', self::tagOf($page->body, 'student'));

        $answer = $browser->post('/local/fixtureone/index.php/form/choice', ['title' => 'Corrected'] + $sent)->json();
        self::assertEquals(['title' => 'Corrected', 'kind' => 'old', 'tags' => ['x', 'gone'], 'size' => 'xl', 'student' => '11'], $answer);

        $refused = $browser->post('/local/fixtureone/index.php/form/choice', ['title' => 'Corrected', 'kind' => 'other'] + $sent);
        self::assertSame('kind', $refused->header('X-Form-Errors'));
    }

    /**
     * The person empties the choices and forgets the title. The form comes back
     * with the choices empty, with or without the mark by which Moodle knows
     * its own form, and what is sent next empties them in the record.
     */
    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function aChoiceThatThePersonEmptiedStaysEmptyWhenAnotherFieldHasAnError(bool $marked): void
    {
        $browser = $this->browserAs([]);
        $path = '/local/fixtureone/index.php/form/choice';
        $sent = self::whatABrowserSends($browser->get($path)->body);
        $mark = array_filter($sent, static fn (string $name): bool => str_starts_with($name, '_qf__'), ARRAY_FILTER_USE_KEY);
        self::assertCount(1, $mark);
        $sent = $marked ? $sent : array_diff_key($sent, $mark);

        $again = $browser->post($path, ['title' => '', 'kind' => '', 'tags' => '_qf__force_multiselect_submission'] + $sent);
        self::assertSame('title', $again->header('X-Form-Errors'), substr($again->body, 0, 600));

        $shown = self::whatABrowserSends($again->body);
        self::assertSame(['', '_qf__force_multiselect_submission'], [$shown['kind'] ?? null, $shown['tags'] ?? null]);

        $answer = $browser->post($path, ['title' => 'Corrected'] + $shown)->json();
        self::assertSame([null, []], [$answer['kind'], $answer['tags']]);
    }

    /**
     * The page has the number of a draft area in the file field from the start,
     * so it is sent with a file in it and without one (FORM-01).
     */
    #[Test]
    public function aFileIsOptionalAndTheOneThatWasChosenArrives(): void
    {
        $user = $this->userWith([]);
        $browser = $this->browserForUser($user);
        $path = '/local/fixtureone/index.php/form/file';
        $sent = ['title' => 'A'] + self::whatABrowserSends($browser->get($path)->body);
        self::assertGreaterThan(0, (int) ($sent['paper'] ?? 0));

        self::assertSame(['errors' => [], 'values' => ['title' => 'A', 'paper' => null]], $browser->post($path, $sent)->json());

        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($user->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => (int) $sent['paper'],
            'filepath' => '/',
            'filename' => 'paper.pdf',
        ], 'content');

        $answer = $browser->post($path, $sent)->json();
        self::assertSame([[], 'paper.pdf', $sent['paper']], [$answer['errors'], $answer['values']['paper']['name'] ?? null, $answer['values']['paper']['uploadToken'] ?? null]);
    }

    /**
     * The fields of the page's form as a browser sends them when the person
     * touches nothing: a list with no option chosen sends its first one.
     *
     * @return array<string, list<string>|string>
     */
    public static function whatABrowserSends(string $html): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
        $sent = [];

        foreach ($document->getElementsByTagName('input') as $input) {
            if (!in_array($input->getAttribute('type'), ['radio', 'checkbox'], true) || $input->hasAttribute('checked')) {
                $sent[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }

        foreach ($document->getElementsByTagName('textarea') as $textarea) {
            $sent[$textarea->getAttribute('name')] = $textarea->textContent;
        }

        foreach ($document->getElementsByTagName('select') as $select) {
            $options = iterator_to_array($select->getElementsByTagName('option'), false);
            $chosen = array_values(array_filter($options, static fn (DOMElement $option): bool => $option->hasAttribute('selected')));

            if ($select->hasAttribute('multiple')) {
                // PHP reads the list over the hidden input of the same name.
                if ($chosen !== []) {
                    $sent[rtrim($select->getAttribute('name'), '[]')] = array_map(static fn (DOMElement $option): string => $option->getAttribute('value'), $chosen);
                }

                continue;
            }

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
