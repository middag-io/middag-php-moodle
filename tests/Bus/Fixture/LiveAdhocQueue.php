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

use core\task\adhoc_task;
use Throwable;

/**
 * An in-memory `task_adhoc` table behind the stub of Moodle's task manager.
 *
 * Queueing assigns an id, `get_next_adhoc_task()` claims a due unlocked row of
 * the class, completing deletes the row and failing unlocks it with the fail
 * delay of Moodle (60 seconds, doubled per failure). It lets a transport test
 * observe what Moodle's manager would have done, without a database.
 *
 * @internal
 */
final class LiveAdhocQueue
{
    public static int $now = 1_000_000;

    /** Whether Moodle's queue refuses new tasks. */
    public static bool $refuse = false;

    /** What Moodle's queue throws for a new task, as its database layer does. */
    public static ?Throwable $failure = null;

    /** @var array<int, adhoc_task> */
    public static array $rows = [];

    /** @var array<int, true> */
    public static array $locked = [];

    /** @var array<int, int> */
    public static array $failures = [];

    /** @var list<array{int, bool, ?string}> */
    public static array $claims = [];

    /** @var list<int> */
    public static array $completed = [];

    private static int $sequence = 0;

    public static function start(): void
    {
        self::reset();
        $GLOBALS['__middag_test_live_adhoc'] = [
            'queue' => self::queue(...),
            'next' => self::next(...),
            'complete' => self::complete(...),
            'failed' => self::failed(...),
            'now' => static fn (): int => self::$now,
        ];
    }

    public static function reset(): void
    {
        unset($GLOBALS['__middag_test_live_adhoc']);
        self::$now = 1_000_000;
        self::$refuse = false;
        self::$failure = null;
        self::$rows = [];
        self::$locked = [];
        self::$failures = [];
        self::$claims = [];
        self::$completed = [];
        self::$sequence = 0;
    }

    public static function queue(adhoc_task $task): false|int
    {
        if (self::$failure instanceof Throwable) {
            throw self::$failure;
        }

        if (self::$refuse) {
            return false;
        }

        $id = ++self::$sequence;
        $task->set_id($id);
        self::$rows[$id] = $task;

        return $id;
    }

    public static function next(int $now, ?bool $checkLimits, ?string $class): ?adhoc_task
    {
        self::$claims[] = [$now, (bool) $checkLimits, $class];

        foreach (self::$rows as $id => $task) {
            $due = (int) $task->get_next_run_time() <= $now;

            if ($due && !isset(self::$locked[$id]) && ($class === null || $task::class === $class)) {
                self::$locked[$id] = true;

                return $task;
            }
        }

        return null;
    }

    public static function complete(adhoc_task $task): void
    {
        $id = (int) $task->get_id();
        unset(self::$rows[$id], self::$locked[$id]);
        self::$completed[] = $id;
    }

    public static function failed(adhoc_task $task): void
    {
        $id = (int) $task->get_id();
        self::$failures[$id] = (self::$failures[$id] ?? 0) + 1;
        $task->set_next_run_time(self::$now + 60 * (2 ** (self::$failures[$id] - 1)));
        unset(self::$locked[$id]);
    }

    /** The ids of the rows still in the table. */
    public static function ids(): array
    {
        return array_keys(self::$rows);
    }
}
