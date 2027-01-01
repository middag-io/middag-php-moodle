<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\DatabaseRows;

use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class DatabaseRowsCasesTest extends MoodleTestCase
{
    protected static function application(): string
    {
        return __DIR__ . '/../Host/App';
    }

    protected static function set(): string
    {
        return 'database-rows';
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): DatabaseRowsAdapter
    {
        return new DatabaseRowsAdapter($suite, $this->project->directory);
    }
}
