<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use core\clock;
use core\di;

/**
 * The time of Moodle's clock, the one a test of Moodle replaces.
 *
 * This is the only read from `core\di` in the library: the queue transports
 * compare and stamp rows with the same clock Moodle's task manager uses.
 *
 * @internal
 */
final class MoodleClock
{
    public static function time(): int
    {
        return di::get(clock::class)->time();
    }
}
