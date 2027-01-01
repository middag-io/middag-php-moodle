<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$translator = 'src/Translation/MoodleTranslator.php';

return [
    'a key that no language has shows as Moodle writes it' => [
        'by' => ['l03'],
        [$translator, 'if (!$this->has($id, $domain, $locale)) {', 'if (false) {'],
    ],
    'nobody is told of a key that no language has' => [
        'by' => ['l03'],
        [$translator, '$this->missing?->nowhere(', '$this->missing?->reset(); [] === ('],
    ],
    'no value enters the text' => [
        'by' => ['l04', 'l05', 'l07'],
        [$translator, '$a->{$this->propertyName((string) $name)} = ', '$a->{"no {$name}"} = '],
    ],
    'the form is the one of English' => [
        'by' => ['l06'],
        [$translator, "\$locale = str_starts_with(\$locale, 'pt_br') ? 'pt_BR' : explode('_', \$locale)[0];", "\$locale = 'en';"],
    ],
    'the hour is of no zone' => [
        'by' => ['l20'],
        ['src/Http/MoodleInputTimeZoneProvider.php', 'return core_date::get_user_timezone_object();', "return new DateTimeZone('UTC');"],
    ],
];
