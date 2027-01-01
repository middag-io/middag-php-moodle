<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use context_user;
use DOMDocument;
use DOMElement;
use Middag\Moodle\Tests\Integration\Fixture\Chrome;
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
     * The page shows the fields that the answers ask for, in the form that was
     * changed and not in the other one, and saves with nothing in a required
     * field that is hidden.
     */
    #[Test]
    public function theFieldsComeAndGoWithTheAnswers(): void
    {
        $browser = $this->browserAs([]);
        $path = '/local/fixtureone/index.php/form/condition';
        $page = $browser->get($path);
        self::assertSame(200, $page->status, substr($page->body, 0, 600));
        self::assertStringNotContainsString('hidden="" class="mb-3 row', $page->body, 'with no script, every field is there');

        $said = Chrome::run($page->body, <<<'JS'
            await new Promise((done) => require(['jquery'], () => setTimeout(done, 500)));
            const forms = Array.from(document.querySelectorAll('form[data-middag-conditions]'));
            const box = (name, form) => Array.from(form.elements).filter((one) => one.name === name || one.name.startsWith(name + '[')).pop();
            const names = ['guardian', 'phone', 'company_name', 'size', 'people', 'since', 'code', 'seven', 'aged', 'long'];
            const state = (form) => names.map((name) => {
                const one = box(name, form);
                const row = one.closest('.row.fitem');
                const mark = row.querySelector('.form-label-addon .text-danger');
                const marked = !row.hidden && mark && mark.checkVisibility();
                const told = one.getAttribute('aria-required') === 'true';
                return (row.hidden ? '-' : '') + name + (marked ? '*' : '') + (!row.hidden && told !== Boolean(marked) ? '?' : '') + (one.disabled ? '!' : '');
            }).join(' ');
            // A box of text tells each letter by one event, and a list tells its choice by the other.
            const change = (name, set, event = 'input') => {
                set(box(name, forms[0]));
                box(name, forms[0]).dispatchEvent(new Event(event, {bubbles: true}));
                return state(forms[0]);
            };
            const title = () => Array.from(forms[0].querySelectorAll('fieldset[id="id_more"] > :not(.fcontainer)')).some((one) => one.checkVisibility());
            const said = {forms: forms.length, start: state(forms[0]), title: title()};
            box('age', forms[0]).focus();
            said.child = change('age', (one) => { one.value = '12'; });
            said.noTitle = title();
            said.focus = document.activeElement === box('age', forms[0]);
            said.chain = change('guardian', (one) => { one.value = 'Ana'; });
            said.seven = change('age', (one) => { one.value = '07'; });
            said.adult = change('age', (one) => { one.value = '30'; });
            said.reachable = box('guardian', forms[0]).checkVisibility();
            said.company = change('company', (one) => { one.checked = true; }, 'change');
            said.size = change('size', (one) => { one.checked = true; }, 'change');
            said.tags = change('tags', (one) => { one.options[0].selected = true; }, 'change');
            said.kind = change('kind', (one) => { one.value = 'b'; }, 'change');
            // The box that turns the date on, and the ones of the date.
            const until = () => ['until[enabled]', 'until[year]'].map((name) => forms[0].elements[name].disabled ? 'off' : 'on').join(' ');
            const kind = (value) => { change('kind', (one) => { one.value = value; }, 'change'); return until(); };
            said.until = [until(), kind('a')];
            forms[0].elements['until[enabled]'].click();
            await wait(50);
            said.until.push(until(), kind('b'), kind('a'));
            kind('b');
            said.story = change('story', (one) => { one.value = 'a\nb'; });
            said.other = state(forms[1]);
            let sent = null;
            forms[0].addEventListener('submit', (event) => { event.preventDefault(); sent = new FormData(forms[0]).has('code'); });
            forms[0].requestSubmit();
            said.sent = sent;
            await wait(50);
            said.after = state(forms[0]);
            return said;
            JS);

        $start = '-guardian -phone company_name -size -people since code* -seven -aged -long';
        self::assertSame([
            'forms' => 2,
            'start' => $start,
            'title' => true,
            'child' => 'guardian* -phone company_name -size -people since code* -seven aged -long',
            'noTitle' => false,
            'focus' => true,
            'chain' => 'guardian* phone company_name -size -people since code* -seven aged -long',
            'seven' => 'guardian* phone company_name -size -people since code* seven aged -long',
            'adult' => '-guardian -phone company_name -size -people since code* -seven aged -long',
            'reachable' => false,
            'company' => '-guardian -phone company_name* size -people since code* -seven aged -long',
            'size' => '-guardian -phone company_name* size people* since code* -seven aged -long',
            'tags' => '-guardian -phone company_name* size people* -since code* -seven aged -long',
            'kind' => '-guardian -phone company_name* size people* -since code! -seven aged -long',
            'until' => ['off off', 'on off', 'on on', 'off off', 'on on'],
            'story' => '-guardian -phone company_name* size people* -since code! -seven aged long',
            'other' => $start,
            'sent' => true,
            'after' => '-guardian -phone company_name* size people* -since code! -seven aged long',
        ], $said);

        $sent = ['code' => 'Z9'] + self::whatABrowserSends($page->body);
        $adult = $browser->post($path, ['age' => '30'] + $sent)->json();
        self::assertSame('2099-05-06', $adult['values']['since'], 'the default, in a year that Moodle does not offer');
        self::assertSame([], $adult['errors'], 'two required fields are hidden, and one of them by a radio with no choice');
        self::assertSame([], array_intersect(['guardian', 'size', 'people'], array_keys($adult['values'])));
        self::assertSame(['guardian'], $browser->post($path, ['age' => '12'] + $sent)->json()['errors']);
        self::assertSame(['people'], $browser->post($path, ['age' => '30', 'company' => '1', 'company_name' => 'X', 'size' => 'l'] + $sent)->json()['errors']);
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
