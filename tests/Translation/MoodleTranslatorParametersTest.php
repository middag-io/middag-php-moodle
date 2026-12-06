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
use stdClass;

/**
 * `%name%` and `{{ name }}` become `$a->name`; with no parameters `$a` is
 * `null`.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorParametersTest extends TranslatorTestCase
{
    #[Test]
    public function aSymfonyPlaceholderBecomesAProperty(): void
    {
        $this->translator()->trans('welcome', ['%name%' => 'Ana', '%count%' => 3]);

        $a = $this->getStringCalls[0][2];
        self::assertInstanceOf(stdClass::class, $a);
        self::assertSame('Ana', $a->name);
        self::assertSame(3, $a->count);
    }

    #[Test]
    public function aValidatorPlaceholderBecomesAProperty(): void
    {
        $this->translator()->trans('welcome', ['{{ name }}' => 'Ana', '{{ limit }}' => 5]);

        $a = $this->getStringCalls[0][2];
        self::assertInstanceOf(stdClass::class, $a);
        self::assertSame('Ana', $a->name);
        self::assertSame(5, $a->limit);
        self::assertFalse(property_exists($a, '{{ name }}'));
    }

    #[Test]
    public function aNameWithoutDelimitersIsKept(): void
    {
        $this->translator()->trans('welcome', ['name' => 'Ana']);

        self::assertSame('Ana', $this->getStringCalls[0][2]->name);
    }

    #[Test]
    public function noParametersGiveNull(): void
    {
        $this->translator()->trans('greeting');

        self::assertNull($this->getStringCalls[0][2]);
    }

    #[Test]
    public function theParametersReachTheStringManagerWithALocale(): void
    {
        $this->translator()->trans('welcome', ['%name%' => 'Ana'], null, 'pt_br');

        $a = $GLOBALS['__middag_test_manager_get_string'][0][2];
        self::assertInstanceOf(stdClass::class, $a);
        self::assertSame('Ana', $a->name);
    }
}
