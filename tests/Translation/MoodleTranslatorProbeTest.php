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

use LogicException;
use Middag\Framework\Translation\TranslationProbeInterface;
use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * `has()` reads the strings of the passed locale or of the current language,
 * rejects the `[[id]]` echo and does not use `string_exists()`, which always
 * looks in the current language. `getLocale()` is the current language.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorProbeTest extends TranslatorTestCase
{
    #[Test]
    public function theTranslatorIsTheProbe(): void
    {
        self::assertInstanceOf(TranslationProbeInterface::class, $this->translator());
    }

    #[Test]
    public function hasUsesTheCurrentLanguageWhenNoLocaleIsPassed(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'pt_br';

        self::assertTrue($this->translator()->has('greeting'));
        self::assertSame([['local_example', 'pt_br']], $GLOBALS['__middag_test_string_loads']);
    }

    #[Test]
    public function hasUsesThePassedLocale(): void
    {
        $translator = $this->translator();
        $GLOBALS['__middag_test_strings']['pt_br']['local_example']['only.in.portuguese'] = 'So em portugues';

        self::assertTrue($translator->has('only.in.portuguese', null, 'pt_br'));
        self::assertFalse($translator->has('only.in.portuguese'), 'the current language is English');
        self::assertFalse($translator->has('only.in.portuguese', null, 'en'));
    }

    #[Test]
    public function hasReadsTheComponentOfTheDomain(): void
    {
        $translator = $this->translator();

        self::assertTrue($translator->has('title', 'mod_other'));
        self::assertFalse($translator->has('title'));
        self::assertTrue($translator->has('greeting', 'validators'));
    }

    #[Test]
    public function anUnknownIdAndTheEchoOfAnIdAreNotPresent(): void
    {
        $translator = $this->translator();

        self::assertFalse($translator->has('no.such.id'));
        self::assertFalse($translator->has('Hello %name%'));
        self::assertFalse($translator->has('[[no.such.id]]'));
    }

    #[Test]
    public function hasNeverAsksStringExists(): void
    {
        $GLOBALS['__middag_test_string_exists'] = static function (): never {
            throw new LogicException('string_exists() always looks in the current language');
        };

        try {
            self::assertTrue($this->translator()->has('greeting', null, 'pt_br'));
        } finally {
            unset($GLOBALS['__middag_test_string_exists']);
        }
    }

    #[Test]
    public function getLocaleIsTheCurrentLanguage(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'pt_br';

        self::assertSame('pt_br', $this->translator()->getLocale());
    }
}
