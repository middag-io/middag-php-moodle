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

use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * An id the catalogue does not hold is formatted by Symfony's
 * `TranslatorTrait` (plural by `%count%`, placeholders), and `get_string()`
 * is not called: Moodle would echo `[[id]]` and print a debugging notice.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorUnknownIdTest extends TranslatorTestCase
{
    #[Test]
    public function theIdComesBackFormatted(): void
    {
        $translator = $this->translator();

        self::assertSame('no.such.id', $translator->trans('no.such.id'));
        self::assertSame('Hello Ada', $translator->trans('Hello %name%', ['%name%' => 'Ada']));
        self::assertSame('Value {{ value }}', $translator->trans('Value {{ value }}'));
        self::assertSame('Value 7', $translator->trans('Value {{ value }}', ['{{ value }}' => '7'], 'validators'));
    }

    #[Test]
    public function aPluralIsChosenByTheCountParameter(): void
    {
        $translator = $this->translator();
        $message = 'one apple|%count% apples';

        self::assertSame('one apple', $translator->trans($message, ['%count%' => 1], null, 'en'));
        self::assertSame('5 apples', $translator->trans($message, ['%count%' => 5], null, 'en'));
        self::assertSame('5 apples', $translator->trans($message, ['%count%' => 5]));
    }

    #[Test]
    public function theStringManagerAndGetStringAreNotCalledForAnUnknownId(): void
    {
        $translator = $this->translator();

        $translator->trans('This value should not be blank.', [], 'validators');
        $translator->trans('Hello %name%', ['%name%' => 'Ada'], null, 'pt_br');

        self::assertSame([], $this->getStringCalls);
        self::assertArrayNotHasKey('__middag_test_manager_get_string', $GLOBALS);
    }
}
