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
use Middag\Framework\Form\FieldFactory;

/**
 * A form with a file that the person may leave out.
 */
final class FixtureFileForm extends AbstractForm
{
    public function schema(): array
    {
        return [
            FieldFactory::text('title')->label('form.title', 'local_fixtureone')->required(),
            FieldFactory::file('paper')->label('file', 'moodle')->accept(['.pdf'])->maxSize(100),
        ];
    }
}
