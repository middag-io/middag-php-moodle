<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Modules;

use Middag\Framework\Tests\Cases\Modules\ModulesAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class ModulesCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'modules';
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): ModulesAdapter
    {
        return new ModulesAdapter($this->project->directory);
    }
}
