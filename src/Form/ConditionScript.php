<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Form;

use InvalidArgumentException;
use Middag\Framework\Form\ConditionEvaluator;
use Middag\Framework\Form\FieldVisibility;
use Middag\Ui\Condition\Condition;
use Middag\Ui\Form\FieldDefinition;
use Middag\Ui\Shared\Enum\FieldType;

/**
 * The conditions of a form in the page that Moodle draws.
 *
 * `hideIf()` and `disabledIf()` of Moodle have half of the comparisons of a
 * condition, and nothing makes a field required. So the page has a script of
 * ours: it hides, disables and requires as the page of `@middag-io/react` and
 * the server do, and answers the same cases of `middag-io/test-cases`. Without
 * JavaScript the page shows every field, and the server applies the conditions.
 *
 * @internal
 */
final class ConditionScript
{
    /**
     * `holds(condition, values)`: the same as `evaluateCondition()` of
     * `@middag-io/react`, whose comments say what each comparison reads.
     */
    public const string HOLDS = <<<'JS'
        const holds = (condition, values) => {
            const has = Object.prototype.hasOwnProperty.call(values, condition.field);
            const value = has ? values[condition.field] : undefined;
            const wanted = condition.value;
            const numeric = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/;
            const number = (one) => {
                if (typeof one === 'boolean') {
                    return one ? 1 : 0;
                }
                if (typeof one === 'string') {
                    return numeric.test(one.trim()) ? Number(one.trim()) : NaN;
                }
                return typeof one === 'number' ? one : NaN;
            };
            const compare = (check) => {
                const [left, right] = [number(value), number(wanted)];
                return Number.isFinite(left) && Number.isFinite(right) && check(left, right);
            };
            const isTruthy = Array.isArray(value)
                ? value.length > 0
                : ![undefined, null, false, 0, '', '0'].includes(value);
            const isMissing = value === undefined || value === null;
            const matches = () => {
                const test = (pattern, flag, text) => {
                    try {
                        return new RegExp(pattern, flag).test(text);
                    } catch (error) {
                        return null;
                    }
                };
                if (test('', 'v', '')) {
                    return test(wanted, 'v', value) === true;
                }
                // A browser before the flag `v`. With `u`, an operation between sets
                // (`&&` or `--` inside a class) is text, so it is not read at all.
                const isOfSets = /\[[^\]]*(?:&&|--)/.test(wanted.replace(/\\[^]/g, 'x'));
                // And only `v` takes these with an escape, inside a class.
                const plain = wanted.replace(/\\([^])/g, (all, one) => ('&!#%,:;<=>@`~'.includes(one) ? one : all));
                return !isOfSets && test(plain, 'u', value) === true;
            };

            switch (condition.operator) {
                case 'equals': return String(value) === String(wanted);
                case 'not_equals': return String(value) !== String(wanted);
                case 'in': return Array.isArray(wanted) && wanted.includes(String(value));
                case 'not_in': return Array.isArray(wanted) && !wanted.includes(String(value));
                case 'gt': return compare((left, right) => left > right);
                case 'gte': return compare((left, right) => left >= right);
                case 'lt': return compare((left, right) => left < right);
                case 'lte': return compare((left, right) => left <= right);
                case 'truthy': return isTruthy;
                case 'falsy': return !isTruthy;
                case 'exists': return !isMissing;
                case 'empty': return isMissing || value === '' || (Array.isArray(value) && value.length === 0);
                case 'matches': return typeof value === 'string' && typeof wanted === 'string' && matches();
                default: return false;
            }
        };
        JS;

    /** Finds the form by its mark, so two forms in a page do not mix, and applies the conditions at each change. */
    private const string APPLY = <<<'JS'
        const form = document.querySelector('form[data-middag-conditions="' + config.form + '"]');
        if (!form) {
            return;
        }
        const {fields} = config;
        const empty = {flag: false, number: null, integer: null, list: []};
        const controls = (name) => Array.from(form.elements).filter((one) =>
            one.name === name || (one.name || '').startsWith(name + '['));

        // What the server reads in the field, before a condition hides it.
        const typed = ({name, kind, fixed}) => {
            if (fixed !== undefined) {
                return fixed;
            }
            const all = controls(name);
            if (kind === 'flag') {
                return all.some((one) => one.type === 'checkbox' && one.checked);
            }
            if (kind === 'list') {
                const list = all.find((one) => one.type === 'select-multiple');
                return list ? Array.from(list.selectedOptions, (one) => one.value).filter((one) => one !== '') : [];
            }
            const chosen = all.some((one) => one.type === 'radio') ? all.find((one) => one.type === 'radio' && one.checked) : all[0];
            // A browser sends the end of a line as two characters, and the server
            // reads it as one in a text of many lines, which is also how it is here.
            const text = !chosen ? '' : (chosen.type === 'textarea' ? chosen.value : chosen.value.replace(/\r?\n/g, '\r\n'));
            if (kind !== 'number' && kind !== 'integer') {
                return text;
            }
            const trimmed = text.trim();
            if (trimmed === '') {
                return null;
            }
            const shape = kind === 'integer' ? /^[+-]?\d+$/ : /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/;
            return shape.test(trimmed) ? Number(trimmed) : text;
        };

        // A hidden field is empty for the ones that read it, so a chain takes some passes.
        const settle = () => {
            const values = (hidden) => Object.fromEntries(fields.map((field) => [
                field.name,
                hidden.has(field.name) ? (field.kind in empty ? empty[field.kind] : '') : typed(field),
            ]));
            const hiddenBy = (now) => {
                const shown = new Set();
                const hidden = new Set();
                fields.forEach(({name, when}) => {
                    const hides = (when.hiddenWhen && holds(when.hiddenWhen, now))
                        || (when.visibleWhen && !holds(when.visibleWhen, now));
                    (hides ? hidden : shown).add(name);
                });
                return new Set(Array.from(hidden).filter((name) => !shown.has(name)));
            };
            const first = hiddenBy(values(new Set()));
            let hidden = first;
            for (let pass = 0; pass <= fields.length; pass++) {
                const next = hiddenBy(values(hidden));
                if (next.size === hidden.size && Array.from(next).every((name) => hidden.has(name))) {
                    return {hidden, now: values(hidden)};
                }
                hidden = next;
            }
            return {hidden: first, now: values(first)};
        };

        const rows = ({name, kind, row}) => Array.from(form.querySelectorAll(kind === 'section'
            // The header of a section holds the fields below it, so only its title leaves.
            ? 'fieldset[id="id_' + name + '"] > :not(.fcontainer)'
            : '.' + row));

        const mark = (field, required) => {
            rows(field).slice(0, 1).forEach((row) => {
                const place = row.querySelector('.form-label-addon') || row.querySelector('label');
                const there = row.querySelector('.form-label-addon .text-danger, [data-middag-required]');
                if (required && !there && place) {
                    const sign = document.createElement('div');
                    sign.innerHTML = config.required;
                    sign.setAttribute('data-middag-required', '');
                    place.prepend(sign);
                } else if (there) {
                    there.hidden = !required;
                }
            });
            controls(field.name).forEach((one) => {
                if (one.type !== 'hidden') {
                    one.toggleAttribute('aria-required', required);
                    if (required) {
                        one.setAttribute('aria-required', 'true');
                    }
                }
            });
        };

        const off = new Set();
        const apply = () => {
            const {hidden, now} = settle();
            fields.filter(({row}) => row).forEach((field) => {
                const {name, when, required} = field;
                const isOff = Boolean(when.disabledWhen) && holds(when.disabledWhen, now);
                rows(field).forEach((row) => {
                    row.hidden = hidden.has(name);
                    // A class of the theme that lays the row out is stronger than `hidden`.
                    row.style.setProperty('display', row.hidden ? 'none' : '', 'important');
                });
                if (when.disabledWhen) {
                    const all = controls(name);
                    // The boxes of a date that is off stay off, as Moodle has them.
                    const enable = all.find((one) => one.type === 'checkbox' && one.name === name + '[enabled]');
                    all.forEach((one) => {
                        one.disabled = isOff || Boolean(enable && one !== enable && !enable.checked);
                        off[isOff ? 'add' : 'delete'](one);
                    });
                }
                mark(field, !isOff && (required || (Boolean(when.requiredWhen) && holds(when.requiredWhen, now))));
            });

            const notice = form.querySelector('[data-middag-emptied]');
            if (notice) {
                const names = fields.filter(({name, held}) => held && hidden.has(name)).map(({label}) => label);
                const said = notice.querySelector('ul');
                if (Array.from(said.children, (one) => one.textContent).join('\n') !== names.join('\n')) {
                    said.replaceChildren(...names.map((label) => {
                        const item = document.createElement('li');
                        item.textContent = label;
                        return item;
                    }));
                }
                notice.firstElementChild.hidden = names.length === 0;
            }
        };

        // A list of Moodle tells its change by jQuery, which also hears the ones of the browser.
        $(form).on('change input', apply);
        // A browser does not send a field that is off, and the server would read it as empty.
        form.addEventListener('submit', () => {
            off.forEach((one) => {
                one.disabled = false;
            });
            setTimeout(apply);
        }, true);
        apply();
        JS;

    /** The fields that are more than one box in Moodle, so nothing can be compared with them. */
    private const array UNREADABLE = [FieldType::Date, FieldType::DateTime, FieldType::Duration, FieldType::File];

    /**
     * What the script reads of each field, or an empty list when no field has a condition.
     *
     * @param list<FieldDefinition> $fields
     * @param array<string, mixed>  $held   what the record holds in each field
     *
     * @return list<array{name: string, kind: string, when: array<string, array{field: string, operator: string, value: list<string>|string}>, fixed?: mixed, row?: string, required?: bool, held?: bool}>
     *
     * @throws InvalidArgumentException when a condition reads a field that Moodle draws in more than one box
     */
    public static function fields(array $fields, array $held): array
    {
        $types = [];

        foreach ($fields as $field) {
            $types[$field->name] = $field->type;
        }

        $all = [];
        $any = false;

        foreach ($fields as $index => $field) {
            $when = [];

            foreach ($field->conditions as $condition) {
                $type = $types[$condition->field] ?? null;

                if (in_array($type, self::UNREADABLE, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'The field "%s" has a condition over "%s", which Moodle draws in more than one box (%s). Make the condition read a checkbox or a list that says the same, or draw this form with the Inertia renderer.',
                        $field->name,
                        $condition->field,
                        $type->value,
                    ));
                }

                // The last one of each kind counts, as on the server.
                $when[$condition->kind] = self::condition($condition);
            }

            $one = ['name' => $field->name, 'kind' => self::kind($field, $held[$field->name] ?? null), 'when' => $when];

            if (FieldVisibility::isFixed($field)) {
                $one['fixed'] = $field->default ?? match ($one['kind']) {
                    'flag' => false,
                    'integer', 'number' => null,
                    'list' => [],
                    default => '',
                };
            }

            if ($when !== []) {
                $any = true;
                $value = $held[$field->name] ?? null;
                $one += [
                    'row' => self::row($index),
                    'required' => $field->constraints->required,
                    'held' => !FieldVisibility::isFixed($field) && !in_array($value, [null, '', [], false], true),
                ];
            }

            $all[] = $one;
        }

        return $any ? $all : [];
    }

    /** The class of the row of a field, by its place in the form. */
    public static function row(int $index): string
    {
        return 'middag-field-' . $index;
    }

    /**
     * A condition as the page reads it, with its value as text.
     *
     * @return array{field: string, operator: string, value: list<string>|string}
     */
    public static function condition(Condition $condition): array
    {
        return [
            'field' => $condition->field,
            'operator' => $condition->operator->value,
            'value' => is_array($condition->value)
                ? array_values(array_map(ConditionEvaluator::wireText(...), $condition->value))
                : ConditionEvaluator::wireText($condition->value),
        ];
    }

    /**
     * The script of one form, for `$PAGE->requires->js_amd_inline()`: it is in
     * the page, and in the answer of a form that Moodle opens in a window.
     *
     * @param array<string, mixed> $config
     */
    public static function for(array $config): string
    {
        $data = json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_INVALID_UTF8_SUBSTITUTE);

        return "require(['jquery'], function($) {\nconst config = {$data};\n" . self::HOLDS . "\n" . self::APPLY . "\n});";
    }

    private static function kind(FieldDefinition $field, mixed $held): string
    {
        return match ($field->type) {
            FieldType::Checkbox, FieldType::Switch => 'flag',
            FieldType::Int => 'integer',
            FieldType::Float, FieldType::Slider => 'number',
            FieldType::Header => 'section',
            default => MformFieldMapper::isList($field, $held) ? 'list' : 'text',
        };
    }
}
