<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use RuntimeException;

/**
 * Handles {@see RecurringPing}.
 *
 * @internal
 */
final class RecurringPingHandler
{
    public static int $runs = 0;

    public static bool $fail = false;

    /** @var list<null|int> the id of `$USER` each run saw */
    public static array $users = [];

    public function __invoke(RecurringPing $command): void
    {
        ++self::$runs;
        self::$users[] = isset($GLOBALS['USER']->id) ? (int) $GLOBALS['USER']->id : null;

        if (self::$fail) {
            throw new RuntimeException('ping failed, password=s3cr3t');
        }
    }

    public static function reset(): void
    {
        self::$runs = 0;
        self::$fail = false;
        self::$users = [];
    }
}
