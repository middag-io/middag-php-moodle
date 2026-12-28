<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database\Internal;

use moodle_database;
use Throwable;
use WeakMap;

/**
 * The first failure inside the library's outermost transaction of each
 * connection: a nested boundary that threw, or a refused statement. It ends the
 * whole transaction also when the code caught it, and the outermost boundary
 * gives it back in place of committing (DB-03).
 *
 * @internal
 */
final class FirstFailure
{
    /** @var null|WeakMap<moodle_database, Throwable> */
    private static ?WeakMap $failures = null;

    public static function keep(moodle_database $db, Throwable $failure): void
    {
        self::$failures ??= new WeakMap();
        self::$failures[$db] ??= $failure;
    }

    public static function of(moodle_database $db): ?Throwable
    {
        return self::$failures[$db] ?? null;
    }

    public static function forget(moodle_database $db): void
    {
        unset(self::$failures[$db]);
    }
}
