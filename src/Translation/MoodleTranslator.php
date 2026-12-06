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

use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Translation\TranslationProbeInterface;
use stdClass;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The Symfony Contracts translator of Moodle, over Moodle's string system.
 *
 * The Symfony `domain` is the Moodle component. A null domain, `messages` and
 * `validators` mean the product's own component; any other domain is used as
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

    public function __construct(
        private HostComponentContextInterface $context,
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
            return (new UnknownIdFormatter($locale ?? current_language()))->trans($id, $parameters, $domain, $locale);
        }

        $component = $this->component($domain);
        $a = $this->toPlaceholder($parameters, $locale);

        if ($locale !== null) {
            return get_string_manager()->get_string($id, $component, $a, $locale);
        }

        return get_string($id, $component, $a);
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
