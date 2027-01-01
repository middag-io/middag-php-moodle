<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database;

use Middag\Framework\Database\AfterCommitQueue;
use Middag\Moodle\Logging\ErrorLogLogger;
use moodle_database;
use WeakMap;

/**
 * The list of work that waits for a commit, one for each connection: the
 * transaction manager and `transaction()` of the connection share it.
 *
 * Moodle has no hook for the end of a transaction. A boundary of this library
 * is tracked when it is the outermost transaction or is inside a tracked one.
 * In a transaction that someone else opened, the library never learns how it
 * ended, so the work asked there does not run.
 *
 * @internal
 */
final class AfterCommit
{
    /** @var null|WeakMap<moodle_database, AfterCommitQueue> */
    private static ?WeakMap $queues = null;

    public static function queue(moodle_database $db): AfterCommitQueue
    {
        self::$queues ??= new WeakMap();

        return self::$queues[$db] ??= new AfterCommitQueue(ErrorLogLogger::filtered());
    }

    /**
     * Call before a boundary opens its transaction.
     *
     * @param bool $outermost whether the boundary opens the outermost transaction
     *
     * @return null|AfterCommitQueue the list to tell how the boundary ends, or
     *                               null when its end decides nothing
     */
    public static function track(moodle_database $db, bool $outermost): ?AfterCommitQueue
    {
        $queue = self::queue($db);

        return $outermost || $queue->isOpen() ? $queue : null;
    }

    public static function add(moodle_database $db, callable $work): void
    {
        $queue = self::queue($db);

        if (!$queue->isOpen() && $db->is_transaction_started()) {
            $queue->refuse('the transaction was not opened by the library, so its end is not seen.');

            return;
        }

        $queue->add($work);
    }
}
