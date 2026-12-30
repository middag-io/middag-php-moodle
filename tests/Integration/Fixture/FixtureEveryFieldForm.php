<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Form\Field\GenericField;
use Middag\Framework\Form\Field\SelectField;
use Middag\Framework\Form\FieldFactory;
use Middag\Ui\Shared\Enum\ConditionOperator;
use Middag\Ui\Shared\Enum\FieldType;

/**
 * A form with one field of each type, named as the type, and the required
 * fields of time beside the ones that may stay empty.
 */
final class FixtureEveryFieldForm extends AbstractForm
{
    public function __construct(FormValidatorInterface $validator, public readonly EntitySourceRegistry $sources)
    {
        parent::__construct($validator);
    }

    public function schema(): array
    {
        $options = ['a' => 'A', 'b' => 'B'];
        $fields = [];

        foreach (FieldType::cases() as $type) {
            $fields[] = match ($type) {
                FieldType::Date => FieldFactory::date('date'),
                FieldType::DateTime => FieldFactory::datetime('datetime'),
                FieldType::Duration => FieldFactory::duration('duration'),
                FieldType::File => FieldFactory::file('file'),
                FieldType::Select => FieldFactory::select('select')->options(['' => '-'] + $options),
                FieldType::Radio => FieldFactory::radio('radio')->options($options),
                FieldType::Multiselect => FieldFactory::multiselect('multiselect')->options($options),
                FieldType::EntityPicker => FieldFactory::entityPicker('entity_picker')->source('fixture/students')->scope(['school' => 77])->saved(11),
                FieldType::NativeSelect, FieldType::Autocomplete => (new SelectField($type->value, $type))->options(['' => '-'] + $options),
                default => new GenericField($type->value, $type),
            };
        }

        return [
            ...$fields,
            FieldFactory::date('date_required')->required(),
            FieldFactory::datetime('datetime_required')->required(),
            FieldFactory::duration('duration_required')->required(),
            FieldFactory::datetime('hidden_moment')->required()->visibleWhen('text', ConditionOperator::Eq, 'show'),
        ];
    }
}
