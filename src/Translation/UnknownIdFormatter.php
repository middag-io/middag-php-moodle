<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Translation;

use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

/**
 * Formats an id the host catalogue does not hold with Symfony's own
 * {@see TranslatorTrait}: pipe plurals chosen by `%count%` and literal
 * placeholders, with no call to Moodle's string manager.
 *
 * It exists because {@see MoodleTranslator} is `readonly` and the trait keeps
 * a mutable locale.
 *
 * @internal
 */
final class UnknownIdFormatter implements TranslatorInterface, LocaleAwareInterface
{
    use TranslatorTrait;

    public function __construct(string $locale)
    {
        $this->setLocale($locale);
    }
}
