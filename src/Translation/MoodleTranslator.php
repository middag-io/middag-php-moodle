<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Translation;

use InvalidArgumentException;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Translation\MissingTexts;
use Middag\Framework\Translation\TranslationProbeInterface;
use stdClass;
use Stringable;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;

/**
 * The Symfony Contracts translator of Moodle, over Moodle's string system.
 *
 * The Symfony `domain` is the Moodle component. A null domain, `messages` and
 * `validators` mean the plugin's own component; any other domain is used as
 * the component name.
 *
 * When the host catalogue holds the id, a call with a `$locale` goes to
 * `get_string_manager()->get_string()` with that locale, and a call without
 * one goes to `get_string()`, whose fourth argument is `$lazyload`, so a
 * locale is never passed to it. When the id is not in the catalogue the
 * translator formats it with Symfony's `TranslatorTrait` and does not call
 * `get_string()`: the Validator hands over message templates as ids, and
 * Moodle would echo `[[id]]` and print a debugging notice for each.
 *
 * Parameters become properties of the `$a` object with the delimiters removed
 * (`%name%` and `{{ name }}` give `$a->name`); with none, `$a` is `null`.
 *
 * When the call gives a number in `%count%`, a text with `|` holds one form for
 * each plural rule of the language, chosen as Symfony does: `1 file|{$a->count}
 * files`. With no number the bar is a character of the text. A bar or a `%`
 * inside a value stays in the value.
 *
 * A key that no language has is said in the log, once for each version of the
 * plugin and each language, and the page goes on with the key. An id that is a
 * sentence, as the ones of the Validator, is the text itself: nothing is missing.
 *
 * `has()` reads the component's strings in the asked locale (the current
 * language when none), because `string_exists()` always looks in the current
 * language, and it never treats the `[[id]]` echo as present.
 * `TranslatorBagInterface` is not implemented: the host catalogue cannot be
 * listed across components at a reasonable cost.
 *
 * @api
 */
final readonly class MoodleTranslator implements TranslatorInterface, TranslationProbeInterface
{
    private const array OWN_COMPONENT_DOMAINS = ['messages', 'validators'];

    /** The two characters that choosing a form reads, hidden while it runs. */
    private const array HIDDEN = ['|' => "\x1E", '%' => "\x1F"];

    public function __construct(
        private HostComponentContextInterface $context,
        private ?MissingTexts $missing = null,
    ) {}

    /**
     * @param array<string, mixed> $parameters
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        if ($id === '') {
            return '';
        }

        if (!$this->has($id, $domain, $locale)) {
            // The strings of a language come with the ones that it falls back to, English
            // at the end, so no language has this one.
            $this->missing?->nowhere($id, $domain ?? $this->context->componentName(), $locale ?? current_language());

            return (new UnknownIdFormatter($locale ?? current_language()))->trans($id, $parameters, $domain, $locale);
        }

        $component = $this->component($domain);
        $a = $this->toPlaceholder($parameters, $locale);
        $count = $parameters['%count%'] ?? null;

        if (is_numeric($count) && $a instanceof stdClass) {
            foreach (get_object_vars($a) as $name => $value) {
                if (is_string($value) || $value instanceof Stringable) {
                    $a->{$name} = strtr((string) $value, self::HIDDEN);
                }
            }
        }

        $text = $locale !== null
            ? get_string_manager()->get_string($id, $component, $a, $locale)
            : get_string($id, $component, $a);

        return is_numeric($count) ? $this->form($text, $count + 0, $locale ?? current_language()) : $text;
    }

    public function getLocale(): string
    {
        return current_language();
    }

    public function has(string $id, ?string $domain = null, ?string $locale = null): bool
    {
        $strings = get_string_manager()->load_component_strings($this->component($domain), $locale ?? current_language());

        return isset($strings[$id]);
    }

    private function component(?string $domain): string
    {
        if ($domain === null || in_array($domain, self::OWN_COMPONENT_DOMAINS, true)) {
            return $this->context->componentName();
        }

        return $domain;
    }

    /**
     * Map the parameters onto Moodle's `$a` placeholder object.
     *
     * @param array<string, mixed> $parameters
     */
    private function toPlaceholder(array $parameters, ?string $locale): ?stdClass
    {
        if ($parameters === []) {
            return null;
        }

        $a = new stdClass();

        foreach ($parameters as $name => $value) {
            $a->{$this->propertyName((string) $name)} = $value instanceof TranslatableInterface ? $value->trans($this, $locale) : $value;
        }

        return $a;
    }

    /**
     * The form of the text that the language takes for this number.
     */
    private function form(string $text, float|int $count, string $locale): string
    {
        if (str_contains($text, '|')) {
            // Moodle writes pt_br and en_us_k12; the plural rules know pt_BR
            // and otherwise the language alone.
            $locale = str_starts_with($locale, 'pt_br') ? 'pt_BR' : explode('_', $locale)[0];
            $chooser = new class implements TranslatorInterface {
                use TranslatorTrait;
            };

            try {
                $text = $chooser->trans($text, ['%count%' => $count], null, $locale);
            } catch (InvalidArgumentException) {
                // A language with more forms than the text, such as the English
                // text shown where a translation is missing: the last form.
                $forms = explode('|', $text);
                $text = $forms[count($forms) - 1];
            }
        }

        return strtr($text, array_flip(self::HIDDEN));
    }

    /**
     * `%name%` and `{{ name }}` give `name`.
     */
    private function propertyName(string $placeholder): string
    {
        if (preg_match('/^(?:%(.+)%|\{\{\s*(.+?)\s*\}\})$/', $placeholder, $matches) === 1) {
            return $matches[2] ?? $matches[1];
        }

        return $placeholder;
    }
}
