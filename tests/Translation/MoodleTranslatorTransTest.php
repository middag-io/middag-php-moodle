<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Translation;

use Middag\Moodle\Translation\MoodleTranslator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The Symfony domain is the Moodle component; a known id with a locale goes to
 * the string manager with that locale, and with no locale it goes to
 * `get_string()`, which takes no language.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorTransTest extends TranslatorTestCase
{
    #[Test]
    public function aLanguageWithMoreFormsThanTheTextTakesTheLastForm(): void
    {
        $GLOBALS['__middag_test_get_string'] = static fn (): string => '1 file|many files';

        foreach (['pl', 'ru'] as $language) {
            $GLOBALS['__middag_test_current_language'] = $language;
            $GLOBALS['__middag_test_strings'][$language]['local_example']['files'] = 'x';

            self::assertSame('many files', $this->translator()->trans('files', ['%count%' => 5]));
        }

        $GLOBALS['__middag_test_current_language'] = 'en_us_k12';
        $GLOBALS['__middag_test_strings']['en_us_k12']['local_example']['files'] = 'x';

        self::assertSame('many files', $this->translator()->trans('files', ['%count%' => 2]));
    }

    #[Test]
    #[DataProvider('ownComponentDomains')]
    public function aNullMessagesOrValidatorsDomainIsThePluginsOwnComponent(?string $domain): void
    {
        self::assertSame('Hello', $this->translator()->trans('greeting', [], $domain));
        self::assertSame('local_example', $this->getStringCalls[0][1]);
    }

    /**
     * @return iterable<string, array{null|string}>
     */
    public static function ownComponentDomains(): iterable
    {
        yield 'null' => [null];

        yield 'messages' => ['messages'];

        yield 'validators' => ['validators'];
    }

    #[Test]
    public function anyOtherDomainIsTheComponentName(): void
    {
        self::assertSame('Other title', $this->translator()->trans('title', [], 'mod_other'));
        self::assertSame('mod_other', $this->getStringCalls[0][1]);
    }

    #[Test]
    public function aKnownIdWithALocaleGoesToTheStringManagerWithTheLocale(): void
    {
        self::assertSame('Ola', $this->translator()->trans('greeting', [], null, 'pt_br'));

        self::assertSame([['greeting', 'local_example', null, 'pt_br']], $GLOBALS['__middag_test_manager_get_string']);
        self::assertSame([], $this->getStringCalls, 'get_string() takes no language, so it is not used with a locale');
    }

    #[Test]
    public function aKnownIdWithNoLocaleGoesToGetStringWithoutALanguage(): void
    {
        self::assertSame('Hello', $this->translator()->trans('greeting'));

        self::assertSame([['greeting', 'local_example', null]], $this->getStringCalls);
        self::assertArrayNotHasKey('__middag_test_manager_get_string', $GLOBALS);
    }

    #[Test]
    public function theLocaleIsPerCallAndTheNextCallIsBackToTheCurrentLanguage(): void
    {
        $translator = $this->translator();

        self::assertSame('Ola', $translator->trans('greeting', [], null, 'pt_br'));
        self::assertSame('Hello', $translator->trans('greeting'));
    }

    #[Test]
    public function aNumberChoosesTheFormOfTheLanguageAndAValueKeepsItsBar(): void
    {
        $GLOBALS['__middag_test_strings']['en']['local_example']['files'] = 'x';
        $GLOBALS['__middag_test_strings']['pt_br']['local_example']['files'] = 'x';
        $GLOBALS['__middag_test_get_string'] = static fn (string $id, string $component, object $a): string => sprintf('1 file of %s|%s files of %s', $a->who, $a->count, $a->who);
        $translator = $this->translator();

        self::assertSame('1 file of a|b %count%', $translator->trans('files', ['%count%' => 1, 'who' => 'a|b %count%']));
        self::assertSame('0 files of Ana', $translator->trans('files', ['%count%' => 0, 'who' => 'Ana']));
    }

    #[Test]
    public function anEmptyIdIsAnEmptyString(): void
    {
        self::assertSame('', $this->translator()->trans(''));
    }
}
