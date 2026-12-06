<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Translation;

use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\TestCase;

/**
 * Base of the translator tests: a string manager that holds the strings of
 * `local_example` and `mod_other` in English and Brazilian Portuguese, the
 * current language, and a `get_string()` that records each call.
 *
 * @internal
 */
abstract class TranslatorTestCase extends TestCase
{
    /** @var list<array{string, string, mixed}> */
    protected array $getStringCalls = [];

    protected function setUp(): void
    {
        $this->getStringCalls = [];
        $GLOBALS['__middag_test_current_language'] = 'en';
        $GLOBALS['__middag_test_strings'] = [
            'en' => [
                'local_example' => ['greeting' => 'Hello', 'welcome' => 'Welcome {$a->name}', 'validation.not_blank' => 'Fill this in'],
                'mod_other' => ['title' => 'Other title'],
            ],
            'pt_br' => [
                'local_example' => ['greeting' => 'Ola', 'welcome' => 'Bem-vindo {$a->name}', 'validation.not_blank' => 'Preencha'],
                'mod_other' => ['title' => 'Outro titulo'],
            ],
        ];
        $GLOBALS['__middag_test_get_string'] = function (string $identifier, string $component, mixed $a): string {
            $this->getStringCalls[] = [$identifier, $component, $a];

            return $GLOBALS['__middag_test_strings'][current_language()][$component][$identifier] ?? '[[' . $identifier . ']]';
        };
        unset($GLOBALS['__middag_test_manager_get_string'], $GLOBALS['__middag_test_string_loads']);
    }

    protected function tearDown(): void
    {
        unset(
            $GLOBALS['__middag_test_current_language'],
            $GLOBALS['__middag_test_strings'],
            $GLOBALS['__middag_test_get_string'],
            $GLOBALS['__middag_test_manager_get_string'],
            $GLOBALS['__middag_test_string_loads'],
        );
    }

    protected function translator(): MoodleTranslator
    {
        return new MoodleTranslator(new MoodleHostContext('local_example'));
    }
}
