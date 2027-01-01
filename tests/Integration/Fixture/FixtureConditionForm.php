<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\FieldFactory;
use Middag\Ui\Shared\Enum\ConditionOperator;

/**
 * A form whose fields come and go by what the person answers: a field for each
 * way that a condition reads or changes a field of Moodle.
 */
final class FixtureConditionForm extends AbstractForm
{
    public function schema(): array
    {
        return [
            FieldFactory::integer('age')->label('Age'),
            FieldFactory::text('guardian')->label('Guardian')->required()->visibleWhen('age', ConditionOperator::Lt, 18),
            FieldFactory::text('phone')->label('Phone')->visibleWhen('guardian', ConditionOperator::Matches, '^A'),
            FieldFactory::checkbox('company')->label('Company'),
            FieldFactory::text('company_name')->label('Company name')->requiredWhen('company', ConditionOperator::Truthy, null),
            FieldFactory::radio('size')->label('Size')->options(['s' => 'Small', 'l' => 'Large'])->hiddenWhen('company', ConditionOperator::Falsy, null),
            FieldFactory::text('people')->label('People')->required()->visibleWhen('size', ConditionOperator::Eq, 'l'),
            FieldFactory::multiselect('tags')->label('Tags')->options(['x' => 'X', 'y' => 'Y']),
            FieldFactory::date('since')->label('Since')->default('2099-05-06')->visibleWhen('tags', ConditionOperator::Empty, null),
            FieldFactory::select('kind')->label('Kind')->options(['a' => 'A', 'b' => 'B', 'c' => 'C']),
            FieldFactory::text('code')->label('Code')->required()->disabledWhen('kind', ConditionOperator::In, ['b', 'c']),
            FieldFactory::date('until')->label('Until')->disabledWhen('kind', ConditionOperator::In, ['b', 'c']),
            FieldFactory::text('seven')->label('Seven')->visibleWhen('age', ConditionOperator::Eq, 7),
            FieldFactory::text('aged')->label('Aged')->visibleWhen('age', ConditionOperator::Exists, null),
            FieldFactory::textarea('story')->label('Story'),
            FieldFactory::text('long')->label('Long')->visibleWhen('story', ConditionOperator::Matches, '^[^]{3}$'),
            FieldFactory::header('more')->label('More')->hiddenWhen('age', ConditionOperator::Eq, 12),
        ];
    }
}
