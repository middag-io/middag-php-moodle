<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Queue\App\src;

/** A class that exists, does something when it is built, and that nobody declared as work. */
final class NotACommand
{
    public function __construct()
    {
        global $CFG;

        touch(unserialize((string) file_get_contents($CFG->dataroot . '/cases-application'))[0] . '/built');
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): self
    {
        return new self();
    }
}
