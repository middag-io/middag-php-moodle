<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Access\App\src;

/** What the application of the cases knows, as the test left it. */
final class World
{
    /** @return array<string, mixed> */
    public function read(): array
    {
        return json_decode((string) file_get_contents(self::folder() . '/world.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function ran(): void
    {
        file_put_contents(self::folder() . '/ran', '1');
    }

    private static function folder(): string
    {
        global $CFG;

        return unserialize((string) file_get_contents($CFG->dataroot . '/cases-application'))[0];
    }
}
