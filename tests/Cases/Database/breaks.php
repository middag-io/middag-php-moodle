<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$database = 'src/Database';

$breaks = [
    'what failed is committed' => [
        'by' => ['d02', 'd03', 'd05'],
        ["{$database}/MoodleConnectionAdapter.php", '$this->db->rollback_delegated_transaction($transaction, $throwable);' . "\n            } catch (Throwable) {\n                // Moodle rethrows what it was given, or", '$transaction->allow_commit();' . "\n            } catch (Throwable) {\n                // Moodle rethrows what it was given, or"],
    ],
    'a failure that the code caught is forgotten' => [
        'by' => ['d04'],
        ["{$database}/MoodleConnectionAdapter.php", '$failure = $outermost ? FirstFailure::of($this->db) : null;', '$failure = null;'],
    ],
    'a removal with no condition is accepted' => [
        'by' => ['d19', 'd49'],
        ["{$database}/MoodleConnectionAdapter.php", 'if ($conditions === []) {', 'if (false) {'],
    ],
    'a repeated key is an error as any other' => [
        'by' => ['d24'],
        ["{$database}/MoodleConnectionAdapter.php", 'return is_string($text) && preg_match(', 'return false && preg_match('],
    ],
    'a change always says that it found one row' => [
        'by' => ['d08', 'd09'],
        ["{$database}/MoodleConnectionAdapter.php", 'return $this->inTransaction($count);', 'return max(1, $this->inTransaction($count));'],
    ],
    'what waits for the commit runs at once' => [
        'by' => ['d12', 'd13'],
        ["{$database}/AfterCommit.php", '$queue->add($work);', '$work();'],
        ["{$database}/AfterCommit.php", 'if (!$queue->isOpen() && $db->is_transaction_started()) {', 'if (false) {'],
        // The second barrier: an e-mail does not leave inside a transaction.
        ["{$database}/MoodleConnectionAdapter.php", 'AfterCommit::queue($this->db)->during($work, $this)', '$work($this)'],
        ["{$database}/MoodleConnectionAdapter.php", '$queue?->open();', ''],
    ],
    'the error has the text of the database' => [
        'by' => ['theErrorOfTheDatabaseIsNotInTheMessageNorInTheLog'],
        ["{$database}/MoodleConnectionAdapter.php", "throw new MiddagPersistenceException('The database refused the statement.', 0, \$exception);", 'throw new MiddagPersistenceException((string) ($exception->debuginfo ?? null), 0, $exception);'],
    ],
    'the version that is recorded is not read' => [
        'by' => ['m01', 'm07'],
        ['src/Persistence/VersionTracker.php', 'return (int) (get_config($this->component, $this->name) ?: 0);', 'return 0;'],
    ],
    'a column that is missing is not noticed' => [
        'by' => ['m02', 'm07'],
        ["{$database}/Schema/XmldbSchemaAdapter.php", 'return $this->dbman->field_exists(new xmldb_table($tableName), new xmldb_field($columnName));', 'return true;'],
    ],
];

if (getenv('DB_TYPE') !== 'pgsql') {
    // Postgres refuses by itself what follows in a transaction that it ended.
    $breaks['what follows a transaction that the server ended is saved alone'] = [
        'by' => ['d06'],
        ["{$database}/Internal/TransactionMark.php", "\$db->execute('START TRANSACTION');", ''],
    ];
    $breaks['nobody says that the server ended the transaction'] = [
        'by' => ['d06', 'd07'],
        ["{$database}/Internal/TransactionMark.php", 'return new MiddagPersistenceException($ended->getMessage(), 0, $failure);', 'return $failure;'],
    ];
}

return $breaks;
