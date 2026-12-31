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

use DateTimeImmutable;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\StandardFormResolver;
use Middag\Moodle\Form\TimeBoxes;
use Middag\Moodle\Tests\Integration\Fixture\Chrome;
use Middag\Moodle\Tests\Integration\Fixture\HttpAnswer;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\SiteBrowser;
use Middag\Ui\Shared\Enum\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * A form with every type of field goes to a real Moodle as a browser sends it,
 * and each value arrives as the form of the framework reads it.
 *
 * @internal
 */
#[CoversClass(MformFieldMapper::class)]
#[CoversClass(StandardFormResolver::class)]
#[CoversClass(TimeBoxes::class)]
final class EveryFieldTest extends MoodleSiteTestCase
{
    private const string PATH = '/local/fixtureone/index.php/form/every';

    private const array SHOWN_ONLY = ['static', 'header'];

    /** What a person writes in each field, as the browser sends it. */
    private const array TYPED = [
        'text' => 'Ana <3 "Bia"', 'textarea' => "one\r\ntwo", 'richtext' => '<b>rich</b>', 'password' => 'pw 1', 'otp' => '123456',
        'email' => 'ana@example.org', 'url' => 'https://example.org/x', 'int' => '7', 'float' => '1.5', 'slider' => '3',
        'select' => 'a', 'multiselect' => ['a', 'b'], 'native_select' => 'b', 'radio' => 'b', 'checkbox' => '1', 'switch' => '1',
        'time' => '10:30', 'autocomplete' => 'a', 'tags' => ['one, two', 'three'], 'hidden' => 'h',
        'date' => ['day' => '9', 'month' => '3', 'year' => '2027', 'enabled' => '1'],
        'datetime' => ['day' => '9', 'month' => '3', 'year' => '2027', 'hour' => '14', 'minute' => '35', 'enabled' => '1'],
        'duration' => ['number' => '2', 'timeunit' => '3600', 'enabled' => '1'],
        'date_required' => ['day' => '9', 'month' => '3', 'year' => '2027'],
        'datetime_required' => ['day' => '9', 'month' => '7', 'year' => '2027', 'hour' => '14', 'minute' => '35'],
        'duration_required' => ['number' => '90', 'timeunit' => '1'],
    ];

    #[Test]
    public function whatAPersonWritesArrives(): void
    {
        $browser = $this->personIn('America/New_York');
        $values = $browser->post(self::PATH, self::over(self::TYPED, $this->sentUntouched($browser)))->json();

        self::assertEqualsCanonicalizing([...array_diff(array_column(FieldType::cases(), 'value'), self::SHOWN_ONLY), 'date_required', 'datetime_required', 'duration_required'], array_keys($values), 'every type is here');
        $read = [
            'textarea' => "one\ntwo",
            'checkbox' => true, 'switch' => true, 'int' => 7, 'float' => 1.5, 'slider' => 3, 'file' => null,
            'date' => '2027-03-09', 'date_required' => '2027-03-09',
            'datetime' => '2027-03-09T14:35-05:00', 'datetime_required' => '2027-07-09T14:35-04:00',
            'duration' => 7200, 'duration_required' => 90,
        ];

        foreach ($read as $name => $value) {
            self::assertSame($value, $values[$name], $name);
        }

        foreach (['text', 'richtext', 'password', 'otp', 'email', 'url', 'select', 'native_select', 'radio', 'time', 'autocomplete', 'hidden', 'multiselect', 'tags'] as $name) {
            self::assertSame(self::TYPED[$name], $values[$name], $name);
        }
    }

    #[Test]
    public function aFormThatNobodyTouchedIsSavedAndInventsNothing(): void
    {
        $browser = $this->personIn('America/New_York');
        $sent = $this->sentUntouched($browser);
        $off = array_filter($sent, static fn (string $name): bool => preg_match('/^(date|datetime|duration)\[/', $name) !== 1, ARRAY_FILTER_USE_KEY);
        self::assertNotSame($sent, $off);

        foreach (['with no JavaScript' => $sent, 'with the boxes off' => $off] as $how => $fields) {
            $values = $browser->post(self::PATH, $fields)->json();
            self::assertSame([null, null, null, null, null, [], []], [$values['date'], $values['datetime'], $values['duration'], $values['int'], $values['float'], $values['tags'], $values['multiselect']], $how);
        }
    }

    #[Test]
    public function aRefusedFormShowsWhatThePersonWrote(): void
    {
        $browser = $this->personIn('America/New_York');
        $typed = ['email' => 'nope', 'int' => '', 'float' => 'abc'] + self::TYPED;
        $again = $browser->post(self::PATH, self::over($typed, $this->sentUntouched($browser)));

        self::assertSame(['email', 'float'], self::refused($again));
        self::assertShown(array_diff_key($typed, ['password' => 0]), $again->body);
    }

    /**
     * An hour that the clock skips is not moved to another one in silence, and a
     * day that the month does not have is no day of the next month.
     */
    #[Test]
    public function aMomentThatDoesNotExistIsRefusedAndShown(): void
    {
        $browser = $this->personIn('America/New_York');
        $typed = [
            'datetime_required' => ['day' => '14', 'month' => '3', 'year' => '2027', 'hour' => '2', 'minute' => '30'],
            'date_required' => ['day' => '31', 'month' => '2', 'year' => '2027'],
        ];
        $again = $browser->post(self::PATH, self::over($typed + self::TYPED, $this->sentUntouched($browser)));

        self::assertSame(['date_required', 'datetime_required'], self::refused($again));
        self::assertShown($typed, $again->body);

        $elsewhere = $this->personIn('UTC');
        $saved = $elsewhere->post(self::PATH, self::over(['datetime_required' => $typed['datetime_required']] + self::TYPED, $this->sentUntouched($elsewhere)))->json();
        self::assertSame('2027-03-14T02:30+00:00', $saved['datetime_required'], 'that hour exists in another zone');
    }

    #[Test]
    public function whatTheRecordHoldsIsShownAndSavedAsItWas(): void
    {
        $held = [
            'date' => '2027-03-09', 'date_required' => '2027-12-31', 'datetime' => '2027-03-09T14:35-05:00', 'datetime_required' => '2027-07-09T14:35-04:00',
            'duration' => '0', 'duration_required' => '7200', 'tags' => ['a <i>', 'b, c'], 'multiselect' => ['b'], 'text' => 'Ana <3', 'int' => '0',
            'native_select' => 'b', 'autocomplete' => 'a',
        ];
        $browser = $this->personIn('America/New_York');
        $page = $browser->get(self::PATH . '?' . http_build_query(['held' => $held], '', '&'));
        self::assertSame(200, $page->status, substr($page->body, 0, 400));
        self::assertStringNotContainsString('<i>', $page->body);
        self::assertSame(1, preg_match('/<select[^>]*name="tags\[\]".*?<\/select>/s', $page->body, $tags), $page->body);
        self::assertStringNotContainsString(get_string('notavailable'), $tags[0]);
        $values = array_intersect_key($browser->post(self::PATH, MformPageTest::whatABrowserSends($page->body))->json(), $held);

        self::assertEqualsCanonicalizing(array_keys($held), array_keys($values));

        foreach (['duration' => 0, 'duration_required' => 7200, 'int' => 0] + $held as $name => $value) {
            self::assertSame($value, $values[$name], $name);
        }
    }

    /**
     * Moodle offers the years from 1900 to 2050, and a browser takes the first
     * one when the year of the record is not there.
     */
    #[Test]
    public function aYearThatMoodleDoesNotOfferIsKept(): void
    {
        $browser = $this->personIn('America/New_York');

        foreach ([['1899-12-31', '1899-06-15T10:20-05:00'], ['2051-06-15', '2099-12-31T18:59-05:00'], ['9999-12-31', '9999-12-31T10:00-05:00'], ['1000-01-01', '2051-01-01T00:00-05:00']] as [$date, $moment]) {
            $held = ['date' => $date, 'date_required' => $date, 'datetime' => $moment, 'datetime_required' => $moment];
            $page = $browser->get(self::PATH . '?' . http_build_query(['held' => $held], '', '&'));
            self::assertSame(200, $page->status, substr($page->body, 0, 400));
            $sent = MformPageTest::whatABrowserSends($page->body);
            $values = $browser->post(self::PATH, $sent)->json();

            foreach (['date', 'date_required'] as $name) {
                self::assertSame($date, $values[$name], $name);
            }

            // An offset may change with the year: the same moment is what counts.
            foreach (['datetime', 'datetime_required'] as $name) {
                self::assertSame((new DateTimeImmutable($moment))->getTimestamp(), (new DateTimeImmutable((string) $values[$name]))->getTimestamp(), $name . ' ' . $moment);
            }

            $again = $browser->post(self::PATH, ['email' => 'nope'] + $sent);
            self::assertSame(['email'], self::refused($again));
            self::assertSame(substr($date, 0, 4), sprintf('%04d', MformPageTest::whatABrowserSends($again->body)['date[year]']), 'after a refusal');
        }
    }

    #[Test]
    public function aDayThatDoesNotExistKeepsItsYearInTheList(): void
    {
        $browser = $this->personIn('UTC');
        $page = $browser->get(self::PATH . '?' . http_build_query(['held' => ['date_required' => '2060-02-10']], '', '&'));
        $again = $browser->post(self::PATH, ['date_required[day]' => '31'] + MformPageTest::whatABrowserSends($page->body));

        self::assertSame(['date_required'], self::refused($again));
        $shown = MformPageTest::whatABrowserSends($again->body);
        self::assertSame(['31', '2', '2060'], [$shown['date_required[day]'], $shown['date_required[month]'], $shown['date_required[year]']]);
    }

    #[Test]
    public function anHourThatDoesNotExistInAFieldThatIsHiddenLosesNothing(): void
    {
        $browser = $this->personIn('America/New_York');
        $skipped = ['day' => '14', 'month' => '3', 'year' => '2027', 'hour' => '2', 'minute' => '30'];
        $typed = ['email' => 'nope', 'text' => 'kept'] + self::TYPED;
        $again = $browser->post(self::PATH, self::over(['hidden_moment' => $skipped] + $typed, $this->sentUntouched($browser)));

        self::assertSame([200, ['email']], [$again->status, self::refused($again)]);
        self::assertShown(array_diff_key($typed, ['password' => 0]) + ['hidden_moment' => $skipped], $again->body);
    }

    /**
     * The calendar of Moodle finds a year by its place in the list.
     */
    #[Test]
    public function theCalendarIsHiddenWhenItWouldLoseTheYear(): void
    {
        $page = $this->personIn('UTC')->get(self::PATH . '?' . http_build_query(['held' => ['date' => '9999-12-31', 'date_required' => '2099-12-31']], '', '&'));

        self::assertSame([false, true, '9999'], Chrome::run($page->body, <<<'JS'
            await new Promise((done) => require(['jquery'], () => setTimeout(done, 500)));
            const {elements} = document.querySelector('form[data-middag-conditions]');
            return [elements['date[calendar]'].checkVisibility(), elements['date_required[calendar]'].checkVisibility(), elements['date[year]'].value];
            JS));
    }

    #[Test]
    public function aValueThatTheListDoesNotHaveIsRefused(): void
    {
        $browser = $this->personIn('UTC');
        $refused = $browser->post(self::PATH, ['native_select' => 'c', 'autocomplete' => 'c'] + $this->sentUntouched($browser));

        self::assertSame(['autocomplete', 'native_select'], self::refused($refused));
    }

    #[Test]
    public function aNewTagCanBeWrittenAndIsSaved(): void
    {
        $browser = $this->personIn('UTC');
        $page = $browser->get(self::PATH);
        // How Moodle tells each list whether the person may write in it.
        self::assertMatchesRegularExpression('/enhance\(\s*"#id_tags",\s*(?:true|1),/', $page->body);
        self::assertDoesNotMatchRegularExpression('/enhance\(\s*"#id_multiselect",\s*(?:true|1),/', $page->body);

        $values = $browser->post(self::PATH, ['tags' => ['<b>new</b>, "one"']] + MformPageTest::whatABrowserSends($page->body))->json();
        self::assertSame(['<b>new</b>, "one"'], $values['tags']);
    }

    #[Test]
    public function aDateAsADatabaseGivesItIsRead(): void
    {
        $browser = $this->personIn('America/New_York');
        $held = ['date' => '2027-03-09 00:00:00', 'datetime' => '2027-03-09 14:35:00'];
        $page = $browser->get(self::PATH . '?' . http_build_query(['held' => $held], '', '&'));
        $values = $browser->post(self::PATH, MformPageTest::whatABrowserSends($page->body))->json();

        self::assertSame(['2027-03-09', '2027-03-09T09:35-05:00'], [$values['date'], $values['datetime']], 'the time is in the zone of the plugin, UTC here');
    }

    #[Test]
    public function aValueOfTheRecordThatCannotBeReadIsAnErrorThatNamesTheField(): void
    {
        $page = $this->personIn('America/New_York')->get(self::PATH . '?' . http_build_query(['held' => ['date_required' => '09/03/2027']], '', '&'));

        self::assertSame(500, $page->status);
        self::assertStringNotContainsString('date_required[year]', $page->body);
    }

    private function personIn(string $zone): SiteBrowser
    {
        global $CFG, $DB;

        self::assertSame('99', (string) $CFG->forcetimezone, 'the site forces no zone');
        $user = $this->userWith([]);
        $DB->set_field('user', 'timezone', $zone, ['id' => $user->id]);

        return $this->browserForUser($user);
    }

    /**
     * What the browser sends of the form as it opens. With JavaScript, it leaves
     * out the boxes of a field that is off.
     *
     * @return array<string, mixed>
     */
    private function sentUntouched(SiteBrowser $browser): array
    {
        $page = $browser->get(self::PATH);
        self::assertSame(200, $page->status, substr($page->body, 0, 400));

        return MformPageTest::whatABrowserSends($page->body);
    }

    /**
     * What a person wrote, over what the page had: a list or a group of boxes goes
     * in the place of the one that was there.
     *
     * @param array<string, mixed> $typed
     * @param array<string, mixed> $page
     *
     * @return array<string, mixed>
     */
    private static function over(array $typed, array $page): array
    {
        return $typed + array_filter($page, static fn (string $name): bool => !isset($typed[strstr($name, '[', true) ?: $name]), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The values with the names of the inputs, as the page has them.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function flat(array $values): array
    {
        $flat = [];

        foreach ($values as $name => $value) {
            if (!is_array($value) || array_is_list($value)) {
                $flat[$name] = $value;

                continue;
            }

            foreach ($value as $box => $one) {
                $flat[$name . '[' . $box . ']'] = $one;
            }
        }

        ksort($flat);

        return $flat;
    }

    /**
     * @param array<string, mixed> $wanted
     */
    private static function assertShown(array $wanted, string $html): void
    {
        $shown = array_intersect_key(MformPageTest::whatABrowserSends($html), self::flat($wanted));
        ksort($shown);
        // HTML reads a line that ends in one character or in two as the same.
        self::assertSame(str_replace("\r\n", "\n", self::flat($wanted)['textarea'] ?? ''), str_replace("\r\n", "\n", $shown['textarea'] ?? ''));
        self::assertSame(array_diff_key(self::flat($wanted), ['textarea' => 0]), array_diff_key($shown, ['textarea' => 0]));
    }

    /**
     * @return list<string>
     */
    private static function refused(HttpAnswer $answer): array
    {
        $names = array_filter(explode(',', $answer->headers['x-form-errors'] ?? ''));
        sort($names);

        return $names;
    }
}
