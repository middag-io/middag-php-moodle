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

use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\StandardFormResolver;
use Middag\Moodle\Form\TimeBoxes;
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
            'checkbox' => true, 'switch' => true, 'int' => 7, 'float' => 1.5, 'slider' => 3, 'file' => null,
            'date' => '2027-03-09', 'date_required' => '2027-03-09',
            'datetime' => '2027-03-09T14:35-05:00', 'datetime_required' => '2027-07-09T14:35-04:00',
            'duration' => 7200, 'duration_required' => 90,
        ];

        foreach ($read as $name => $value) {
            self::assertSame($value, $values[$name], $name);
        }

        foreach (['text', 'textarea', 'richtext', 'password', 'otp', 'email', 'url', 'select', 'native_select', 'radio', 'time', 'autocomplete', 'hidden', 'multiselect', 'tags'] as $name) {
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
        ];
        $browser = $this->personIn('America/New_York');
        $page = $browser->get(self::PATH . '?' . http_build_query(['held' => $held], '', '&'));
        self::assertSame(200, $page->status, substr($page->body, 0, 400));
        self::assertStringNotContainsString('<i>', $page->body);
        $values = array_intersect_key($browser->post(self::PATH, MformPageTest::whatABrowserSends($page->body))->json(), $held);

        self::assertEqualsCanonicalizing(array_keys($held), array_keys($values));

        foreach (['duration' => 0, 'duration_required' => 7200, 'int' => 0] + $held as $name => $value) {
            self::assertSame($value, $values[$name], $name);
        }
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
