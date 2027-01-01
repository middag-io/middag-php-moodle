<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Database\Internal;

use core\exception\coding_exception;
use ddl_exception;
use dml_exception;
use Middag\Framework\Exception\MiddagDuplicateRecordException;
use Middag\Framework\Exception\MiddagPersistenceException;
use moodle_transaction;
use Throwable;

/**
 * What Moodle throws becomes our type, with no text of the database in the
 * message (DB-09): that text may hold data of a person. Moodle's exception stays
 * in `previous`, for the log.
 *
 * @internal
 */
final class DatabaseRefusal
{
    /**
     * @template T
     *
     * @param callable(): T $call
     *
     * @return T
     */
    public static function translated(callable $call, string $message = 'The database refused the statement.'): mixed
    {
        try {
            return $call();
        } catch (coding_exception|ddl_exception|dml_exception $exception) {
            throw self::isRepeatedKey($exception)
                ? new MiddagDuplicateRecordException('A record with that key already exists.', 0, $exception)
                : new MiddagPersistenceException($message, 0, $exception);
        }
    }

    /**
     * The commit too: PostgreSQL leaves a deferred check for it, and a connection may be lost.
     */
    public static function commit(moodle_transaction $transaction): void
    {
        self::translated(static function () use ($transaction): void {
            $transaction->allow_commit();
        }, 'The database refused the commit.');
    }

    /**
     * Moodle hands over the server's text and no error code, so a repeated key
     * is told by that text: MySQL and MariaDB, PostgreSQL, SQL Server. A
     * server that answers in another language gives the general error.
     */
    private static function isRepeatedKey(Throwable $exception): bool
    {
        $text = $exception instanceof dml_exception ? (get_object_vars($exception)['error'] ?? null) : null;

        return is_string($text) && preg_match('/^Duplicate entry |duplicate key value violates unique constraint|Cannot insert duplicate key/', $text) === 1;
    }
}
