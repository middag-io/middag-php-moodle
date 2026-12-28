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

use Middag\Framework\Form\ChoiceContext;
use Middag\Framework\Form\Contract\EntitySourceInterface;

/**
 * Students of a school: 12 may be chosen; 11 left it, and only its name can
 * still be read.
 */
final readonly class FixtureStudentSource implements EntitySourceInterface
{
    public function resolve(ChoiceContext $context, string $search = '', int $limit = 20): array
    {
        return [['value' => 12, 'label' => 'Rui']];
    }

    public function choosable(ChoiceContext $context, array $values): array
    {
        $rows = [];

        foreach ($values as $value) {
            if ((int) $value === 12) {
                $rows[] = ['value' => 12, 'label' => 'Rui', 'allowed' => true];
            } elseif ((int) $value === 11 && in_array(11, $context->saved, true)) {
                $rows[] = ['value' => 11, 'label' => 'Ana <i>', 'allowed' => false];
            }
        }

        return $rows;
    }
}
