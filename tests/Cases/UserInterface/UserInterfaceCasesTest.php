<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\UserInterface;

use Middag\Framework\Tests\Cases\UserInterface\UserInterfaceAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;
use Middag\Moodle\Tests\Cases\Host\Tables;

/** @internal */
final class UserInterfaceCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'user-interface';
    }

    protected static function elsewhere(): array
    {
        // The headers of a page are of Moodle and of its server, and the browser writes the address of a list.
        return ['i03' => [], 'i04' => [], 'i06' => [1]];
    }

    protected static function known(): array
    {
        return [];
    }

    protected function adapter(array $suite, array $case, string $path): UserInterfaceAdapter
    {
        global $DB;

        // The rows of the list, in the database of the site.
        (new Tables())->create('records', ['name', 'state', ['name' => 'created_at', 'type' => 'int', 'length' => 10]], false);

        foreach ($suite['world']['rows'] as ['id' => $id, 'state' => $state]) {
            $DB->insert_record('local_cases_records', (object) ['name' => "Record {$id}", 'state' => $state, 'created_at' => $id]);
        }

        return new UserInterfaceAdapter($suite, $this->project);
    }
}
