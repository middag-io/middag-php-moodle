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
use Middag\Framework\Form\Contract\FormValidatorInterface;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Form\FieldFactory;

/**
 * The form of a record whose choices are not all offered any more.
 */
final class FixtureChoiceForm extends AbstractForm
{
    public function __construct(FormValidatorInterface $validator, public readonly EntitySourceRegistry $sources)
    {
        parent::__construct($validator);
    }

    public function schema(): array
    {
        return [
            FieldFactory::text('title')->label('form.title', 'local_fixtureone')->required(),
            FieldFactory::select('kind')->label('course', 'moodle')->options(['' => 'None', 'a' => 'A', 'b' => 'B'])->saved('old'),
            FieldFactory::multiselect('tags')->options(['x' => 'X', 'y' => 'Y'])->saved('x', 'gone'),
            FieldFactory::radio('size')->options(['s' => 'Small', 'l' => 'Large'])->saved('xl'),
            FieldFactory::entityPicker('student')->source('fixture/students')->scope(['school' => 77])->saved(11),
        ];
    }
}
