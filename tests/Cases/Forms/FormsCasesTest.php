<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Forms;

use Middag\Framework\Tests\Cases\Forms\FormsAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class FormsCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'forms';
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): FormsAdapter
    {
        return new FormsAdapter($suite, $this->project);
    }
}
