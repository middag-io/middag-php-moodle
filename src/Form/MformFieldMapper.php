<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Form;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Form\Schema\ChoiceDeclaration;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Shared\Date\UtcInputTimeZoneProvider;
use Middag\Framework\Translation\ScreenText;
use Middag\Moodle\Runtime\MoodleHostContext;
use Middag\Moodle\Translation\MoodleTranslator;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Shared\Enum\FieldType;
use Middag\Ui\Shared\ValueObject\Translatable;
use Stringable;

/**
 * Maps a FieldDefinition to a MformElementSpec ready for MformRenderer.
 *
 * Does NOT import or depend on moodleform. PARAM_* constants are resolved at
 * call time inside MformRenderer, which runs inside a Moodle bootstrap context.
 * The mapper only constructs specs using PHP constants that are defined when
 * the Moodle lib is loaded.
 *
 * @internal
 */
final class MformFieldMapper
{
    /**
     * Unit sizes in seconds the mform duration element can show: seconds,
     * minutes, hours, days and weeks.
     *
     * @var list<int>
     */
    private const array DURATION_UNITS = [1, 60, 3600, 86400, 604800];

    /** The types that this mapper draws with a list of options. */
    private const array CHOICES = [FieldType::Select, FieldType::NativeSelect, FieldType::Multiselect, FieldType::Radio, FieldType::Autocomplete, FieldType::EntityPicker, FieldType::Tags];

    /**
     * What Moodle's autocomplete reads. Anything else would go to the page as
     * an attribute of the element, the scope that the server decided included.
     */
    private const array AUTOCOMPLETE_ATTRIBUTES = [
        'ajax' => true,
        'casesensitive' => true,
        'multiple' => true,
        'noselectionstring' => true,
        'placeholder' => true,
        'showsuggestions' => true,
        'tags' => true,
        'valuehtmlcallback' => true,
    ];

    /**
     * @param null|EntitySourceRegistry      $sources gives the name of a record that a picker holds; without it the picker shows its id
     * @param null|ScreenText                $texts   translates the label and says in the log, once, a text that has no translation; without it the label is translated and the log says nothing
     * @param InputTimeZoneProviderInterface $zones   gives the zone of a date with its time that has no offset, the same one that the form reads it in
     */
    public function __construct(
        private readonly ?EntitySourceRegistry $sources = null,
        private readonly ?ScreenText $texts = null,
        private readonly InputTimeZoneProviderInterface $zones = new UtcInputTimeZoneProvider(),
    ) {}

    /**
     * A value of the form as the field of time of Moodle takes it.
     *
     * @param bool $sent whether the person sent the value: Moodle shows again what was sent
     *
     * @throws InvalidArgumentException when a value of the record, or a default, cannot be read; the message names the field and never has the value
     */
    public function time(FieldType $type, string $field, mixed $value, bool $sent = false): mixed
    {
        try {
            return TimeBoxes::show($type, $value, $this->zones->inputTimeZone());
        } catch (InvalidArgumentException $unreadable) {
            if ($sent) {
                return null;
            }

            throw new InvalidArgumentException(sprintf('The field "%s" has a value that the form cannot read. %s', $field, $unreadable->getMessage()), 0, $unreadable);
        }
    }

    /**
     * Whether the person chooses more than one in the field.
     *
     * @param mixed $current what the form shows in the field
     */
    public static function isList(FieldDefinition $def, mixed $current): bool
    {
        return match ($def->type) {
            FieldType::Multiselect, FieldType::Tags => true,
            FieldType::EntityPicker, FieldType::Autocomplete => is_array($current ?? $def->default)
                || count(ChoiceDeclaration::context($def)->saved) > 1
                || isset($def->attributes['max_items']),
            default => false,
        };
    }

    /**
     * Produce a MformElementSpec for the given field definition.
     *
     * Label: a string is written as it is, a translatable label is translated
     * for the person, and a field with none shows a text made from its name.
     *
     * @param mixed $current what the form shows in the field
     * @param bool  $given   whether the form says it: a null is then the empty choice of the person, and otherwise the field shows what the record holds, or the default
     */
    public function map(FieldDefinition $def, mixed $current = null, bool $given = false): MformElementSpec
    {
        $label = $this->label($def);
        $isChoice = in_array($def->type, self::CHOICES, true);
        $saved = $isChoice ? ChoiceDeclaration::context($def)->saved : [];
        $isList = self::isList($def, $current);
        $chosen = match (true) {
            $given || $current !== null => $current,
            $saved === [] => $def->default,
            default => $isList ? $saved : $saved[0],
        };
        [$options, $kept] = $isChoice ? $this->choices($def, $chosen) : [[], []];

        return match ($def->type) {
            FieldType::Text => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Textarea => new MformElementSpec(
                element: 'textarea',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Password => new MformElementSpec(
                element: 'passwordunmask',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Email => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Url => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Int => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Float => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Select, FieldType::NativeSelect => new MformElementSpec(
                element: 'select',
                name: $def->name,
                label_html: $label,
                options: $options,
                param_type: PARAM_RAW,
                default: $chosen,
                rule: $def->constraints->required ? ['required'] : null,
                kept: $kept,
            ),
            FieldType::Multiselect => new MformElementSpec(
                element: 'autocomplete',
                name: $def->name,
                label_html: $label,
                options: $options,
                element_args: ['multiple' => true],
                param_type: PARAM_RAW,
                default: $chosen,
                rule: $def->constraints->required ? ['required'] : null,
                kept: $kept,
            ),
            // Moodle has a list in which the person writes: each entry is one tag.
            FieldType::Tags => new MformElementSpec(
                element: 'autocomplete',
                name: $def->name,
                label_html: $label,
                options: $options,
                element_args: ['multiple' => true, 'tags' => true],
                param_type: PARAM_RAW,
                default: $chosen,
                rule: $def->constraints->required ? ['required'] : null,
                kept: $kept,
            ),
            FieldType::Radio => new MformElementSpec(
                element: 'radio',
                name: $def->name,
                label_html: $label,
                options: $options,
                param_type: PARAM_RAW,
                default: $chosen,
                rule: $def->constraints->required ? ['required'] : null,
                kept: $kept,
            ),
            FieldType::Checkbox => new MformElementSpec(
                element: 'advcheckbox',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_INT,
                default: $def->default,
            ),
            FieldType::Switch => new MformElementSpec(
                element: 'advcheckbox',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_INT,
                default: $def->default,
            ),
            FieldType::Date => new MformElementSpec(
                element: 'date_selector',
                name: $def->name,
                label_html: $label,
                element_args: ['optional' => !$def->constraints->required],
                default: $this->time($def->type, $def->name, $def->default),
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::DateTime => new MformElementSpec(
                element: 'date_time_selector',
                name: $def->name,
                label_html: $label,
                element_args: ['optional' => !$def->constraints->required],
                default: $this->time($def->type, $def->name, $def->default),
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::Duration => new MformElementSpec(
                element: 'duration',
                name: $def->name,
                label_html: $label,
                element_args: ['optional' => !$def->constraints->required] + $this->durationOptions($def->attributes),
                default: $this->time($def->type, $def->name, $def->default),
                rule: $def->constraints->required ? ['required'] : null,
            ),
            FieldType::File => new MformElementSpec(
                element: 'filepicker',
                name: $def->name,
                label_html: $label,
            ),
            FieldType::EntityPicker, FieldType::Autocomplete => new MformElementSpec(
                element: 'autocomplete',
                name: $def->name,
                label_html: $label,
                options: $options,
                element_args: array_filter(array_intersect_key($def->attributes, self::AUTOCOMPLETE_ATTRIBUTES), static fn (mixed $value): bool => $value !== null)
                    + ($isList ? ['multiple' => true] : []),
                param_type: PARAM_RAW,
                default: $chosen,
                rule: $def->constraints->required ? ['required'] : null,
                kept: $kept,
            ),
            FieldType::Hidden => new MformElementSpec(
                element: 'hidden',
                name: $def->name,
                label_html: '',
                param_type: PARAM_RAW,
                default: $def->default,
            ),
            FieldType::Static => new MformElementSpec(
                element: 'static',
                name: $def->name,
                label_html: $label,
            ),
            FieldType::Header => new MformElementSpec(
                element: 'header',
                name: $def->name,
                label_html: $label,
            ),
            // Moodle has no element for these, so they are a box of text:
            // richtext, otp, slider and time. A new type of the catalog is one too.
            default => new MformElementSpec(
                element: 'text',
                name: $def->name,
                label_html: $label,
                param_type: PARAM_RAW,
                default: $def->default,
                rule: $def->constraints->required ? ['required'] : null,
            ),
        };
    }

    /**
     * A text of the library for the person who fills the form: the string of
     * the plugin with this id, or the English one that comes with the library.
     */
    public function text(string $id, string $english): string
    {
        $text = $this->texts?->of(new Translatable($id, 'messages')) ?? $id;

        return $text === $id ? $english : $text;
    }

    /**
     * The label as Moodle writes it, which is HTML. The strings of a language
     * come from who wrote the plugin; a value inside them can come from a person.
     */
    public function label(FieldDefinition $def): string
    {
        if ($def->label instanceof Translatable) {
            $safe = array_map(static fn (mixed $value): mixed => is_string($value) || $value instanceof Stringable ? s((string) $value) : $value, $def->label->params);

            // A mapper built by hand has no component of its own, and a label names its own.
            return ($this->texts ?? new ScreenText(new MoodleTranslator(new MoodleHostContext('core_form'))))->of(new Translatable($def->label->key, $def->label->domain, $safe));
        }

        if (is_string($def->label) && $def->label !== '') {
            return $def->label;
        }

        return ucfirst(str_replace('_', ' ', $def->name));
    }

    /**
     * The options of a field of choice, by value, and which of them are there
     * because the record or the form holds them. A browser that does not find
     * the value in the list chooses the first option, and the person saves
     * another value without seeing it.
     *
     * @return array{array<int|string, mixed>, array<int|string, bool>}
     */
    private function choices(FieldDefinition $def, mixed $current): array
    {
        $loader = $def->attributes['options_loader'] ?? null;
        $loaded = $loader instanceof Closure ? $loader() : null;
        $options = [];
        $kept = [];

        foreach (is_array($loaded) ? $loaded : $def->options as $value => $option) {
            if (!is_array($option) || !isset($option['value'], $option['label']) || !is_scalar($option['value'])) {
                $options[$value] = $option;

                continue;
            }

            $options[(string) $option['value']] = $option['label'];

            if (($option['allowed'] ?? true) === false) {
                $kept[(string) $option['value']] = true;
            }
        }

        $context = ChoiceDeclaration::context($def);
        $held = [];

        foreach ([...$context->saved, ...(is_array($current) ? array_values($current) : [$current])] as $value) {
            $value = $value instanceof BackedEnum ? $value->value : $value;

            if ((is_int($value) || (is_string($value) && $value !== '')) && !array_key_exists($value, $options)) {
                $held[(string) $value] = $value;
            }
        }

        if ($held === []) {
            return [$options, $kept];
        }

        $key = ChoiceDeclaration::sourceKey($def);
        $asked = $key !== null && $this->sources?->has($key) === true;
        $found = [];

        foreach ($asked ? $this->sources->choosable($key, $context, array_values($held)) : [] as $row) {
            $found[(string) $row['value']] = $row;
        }

        foreach (array_keys($held) as $value) {
            $options[$value] = $found[$value]['label'] ?? (string) $value;
            $kept[$value] = match (true) {
                // The person writes a tag, so it is never one that cannot be chosen.
                $def->type === FieldType::Tags => false,
                $asked => ($found[$value]['allowed'] ?? false) === false,
                // A picker that nobody could ask says nothing about the value.
                default => $def->type !== FieldType::EntityPicker,
            };
        }

        return [$options, $kept];
    }

    /**
     * Build the options of the mform duration element from the `units` and
     * `default_unit` attributes a DurationField sets.
     *
     * The mform element only knows the units in DURATION_UNITS and throws on
     * a default unit it does not offer, so the units are cast to int, reduced
     * to that set without repetition, and the default unit is passed only when
     * the element offers it. Units the element cannot show are dropped; with
     * none left, the element keeps its own units.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array{units?: list<int>, defaultunit?: int}
     */
    private function durationOptions(array $attributes): array
    {
        $options = [];

        $units = [];
        if (is_array($attributes['units'] ?? null)) {
            foreach ($attributes['units'] as $unit) {
                if (!is_int($unit) && !is_numeric($unit)) {
                    continue;
                }
                $unit = (int) $unit;
                if (in_array($unit, self::DURATION_UNITS, true) && !in_array($unit, $units, true)) {
                    $units[] = $unit;
                }
            }
        }
        if ($units !== []) {
            $options['units'] = $units;
        }

        $default = $attributes['default_unit'] ?? null;
        if (is_int($default) || is_numeric($default)) {
            $default = (int) $default;
            $offered = $units !== [] ? $units : self::DURATION_UNITS;
            if (in_array($default, $offered, true)) {
                $options['defaultunit'] = $default;
            }
        }

        return $options;
    }
}
