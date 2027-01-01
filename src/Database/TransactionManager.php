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

use core\exception\moodle_exception;
use Exception;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Moodle\Database\Internal\DatabaseRefusal;
use Middag\Moodle\Database\Internal\FirstFailure;
use Middag\Moodle\Database\Internal\TransactionMark;
use Middag\Moodle\Support\DbSupport;
use Throwable;

/**
 * The transaction manager over Moodle's delegated transactions
 * (`$DB->start_delegated_transaction()`).
 *
 * A Throwable that is not an `Exception` is wrapped in a `moodle_exception`
 * for Moodle's `rollback()`, which takes an `Exception`; the original
 * Throwable is the one rethrown or returned.
 *
 * Nesting, the point the framework leaves host-defined: Moodle has no
 * savepoint. A boundary opened inside an open one is a nested delegated
 * transaction, and its rollback rolls back nothing on its own: it marks the
 * whole transaction for rollback and rethrows the same Throwable. The
 * enclosing transaction is then doomed. Its later commit, even when the caller
 * caught the inner failure and the outer operation returned, throws that
 * failure, and nothing written in either boundary is kept. Treat an inner
 * failure as fatal to the enclosing transaction and do not catch it to go on.
 *
 * The outermost boundary leaves no transaction open and does nothing to a
 * transaction it did not open: after a failure it rolls the database
 * transaction back (`force_transaction_rollback()`) when Moodle left it open,
 * a doomed commit or an inner transaction the operation leaked included.
 * A boundary inside a transaction the caller opened only rethrows.
 *
 * Right before the commit it asks the database whether the transaction is
 * still there ({@see TransactionMark}): when the server ended it, for a lost
 * deadlock that the operation caught, the boundary fails instead of answering
 * as if it had saved.
 *
 * `executeGraceful()` returns the Throwable only at the outermost boundary,
 * once Moodle's transaction is fully unwound; nested, it rethrows. A doomed
 * outermost graceful boundary therefore returns the first inner failure, after
 * the rollback. A commit that the database refuses gives a
 * `MiddagPersistenceException`, with the exception of Moodle in `previous`. The
 * operation must not return a Throwable: the boundary would commit and return
 * it, and the caller would read a committed write as a failure. An operation
 * that has a Throwable to report throws it.
 *
 * @api
 */
final class TransactionManager implements TransactionManagerInterface
{
    /**
     * {@inheritDoc}
     */
    public function executeAtomic(callable $operation): mixed
    {
        global $DB;

        $outermost = !$DB->is_transaction_started();
        $queue = AfterCommit::track($DB, $outermost);
        if ($outermost) {
            FirstFailure::forget($DB);
        }

        $transaction = DbSupport::startDelegatedTransaction();
        $queue?->open();

        try {
            $mark = TransactionMark::place($DB);
            $result = AfterCommit::queue($DB)->during($operation);
            $this->refuseAfterAFailure($outermost, $mark);
            $mark->assertStands();
            DatabaseRefusal::commit($transaction);
        } catch (Throwable $throwable) {
            $queue?->rollback();

            if (!$outermost) {
                FirstFailure::keep($DB, $throwable);
            }

            // Cast strictly to moodle_exception logic because moodle_transaction->rollback() fails on generic non-Exception Throwables
            $cast_e = $throwable instanceof Exception ? $throwable : new moodle_exception('dmltransactionexception', 'error', '', null, $throwable->getMessage());

            try {
                $transaction->rollback($cast_e);
            } catch (Exception) {
                // Intentionally suppressed: Moodle rollback may throw internally; original exception is re-thrown below.
            }

            $this->closeDoomedTransaction($outermost);

            throw $throwable; // Re-throw original for strict stack traces
        }

        $queue?->commit();

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function executeGraceful(callable $operation): mixed
    {
        global $DB;

        $outermost = !$DB->is_transaction_started();
        $queue = AfterCommit::track($DB, $outermost);
        if ($outermost) {
            FirstFailure::forget($DB);
        }

        $transaction = DbSupport::startDelegatedTransaction();
        $queue?->open();

        try {
            $mark = TransactionMark::place($DB);
            $result = AfterCommit::queue($DB)->during($operation);
            $this->refuseAfterAFailure($outermost, $mark);
            $mark->assertStands();
            DatabaseRefusal::commit($transaction);
        } catch (Throwable $throwable) {
            $queue?->rollback();

            if (!$outermost) {
                FirstFailure::keep($DB, $throwable);
            }

            $cast_e = $throwable instanceof Exception ? $throwable : new moodle_exception('dmltransactionexception', 'error', '', null, $throwable->getMessage());

            try {
                // Moodle unconditionally forces this rollback call to throw!
                $transaction->rollback($cast_e);
            } catch (Exception) {
                // Intentionally suppressed: Moodle forces rollback() to throw; exception is evaluated below.
            }

            $this->closeDoomedTransaction($outermost);

            // Central Intelligence:
            // - If $DB->is_transaction_started() is now false, the DB has completely unwound (Outermost wrapper) => safe to swallow!
            // - If $DB->is_transaction_started() is true, the DB is at a nested point and forced to be aborted => unsafe to swallow!

            if ($DB->is_transaction_started()) {
                throw $throwable;
            }

            // Returns the graceful failure bypassing the fatal framework halt
            return $throwable;
        }

        $queue?->commit();

        return $result;
    }

    /**
     * {@inheritDoc}
     *
     * In a transaction opened on `$DB` without this library the work does not
     * run, and the log says it: Moodle does not tell how that one ends.
     */
    public function afterCommit(callable $work): void
    {
        global $DB;

        AfterCommit::add($DB, $work);
    }

    /**
     * A failure that the operation caught still ends the transaction: the
     * outermost boundary throws it where it would commit.
     *
     * @throws Throwable the first failure
     */
    private function refuseAfterAFailure(bool $outermost, TransactionMark $mark): void
    {
        global $DB;

        $failure = $outermost ? FirstFailure::of($DB) : null;

        if ($failure instanceof Throwable) {
            throw $mark->explain($failure);
        }
    }

    /**
     * The outermost boundary leaves no transaction open. When an inner
     * boundary doomed the transaction, Moodle refuses the outer commit and
     * the outer rollback() throws on the already-disposed transaction, so
     * the database transaction would stay open until Moodle's own cleanup:
     * roll it back here.
     */
    private function closeDoomedTransaction(bool $outermost): void
    {
        global $DB;

        if ($outermost && $DB->is_transaction_started()) {
            $DB->force_transaction_rollback();
        }
    }
}
