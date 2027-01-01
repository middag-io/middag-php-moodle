<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

/** The side of the work: it says that it began, and waits for how it ends. */
final class HeldWork
{
    private static int $count = 0;

    /**
     * @param array<string, mixed> $begun
     *
     * @return array<string, mixed> what the test said to do
     */
    public static function run(array $begun): array
    {
        global $CFG;

        $folder = unserialize((string) file_get_contents($CFG->dataroot . '/cases-application'))[0];
        $file = sprintf('%s/begun-%d-%d.json', $folder, getmypid(), ++self::$count);
        // To open it waits for the other side, with no clock.
        posix_mkfifo("{$file}.end", 0o600);
        file_put_contents("{$file}.new", json_encode($begun, JSON_THROW_ON_ERROR));
        rename("{$file}.new", $file);

        return json_decode((string) file_get_contents("{$file}.end"), true, 512, JSON_THROW_ON_ERROR);
    }
}
