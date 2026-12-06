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
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * `TranslatorBagInterface` is evaluated and not implemented: the host
 * catalogue cannot be listed across components at a reasonable cost.
 *
 * @internal
 */
#[CoversClass(MoodleTranslator::class)]
final class MoodleTranslatorHasNoBagTest extends TestCase
{
    #[Test]
    public function theTranslatorDoesNotImplementTheBag(): void
    {
        self::assertNotContains(TranslatorBagInterface::class, class_implements(MoodleTranslator::class));
        self::assertFalse(method_exists(MoodleTranslator::class, 'getCatalogue'));
        self::assertFalse(method_exists(MoodleTranslator::class, 'getCatalogues'));
    }
}
