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

use dml_exception;
use Middag\Framework\Bus\Contract\RecurringTurnStoreInterface;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;

/**
 * The turns of the queued runs of a plugin, one setting of the plugin for each
 * recurring command that has a run in the queue. Moodle takes them out with the
 * plugin.
 *
 * It reads and writes the table of the settings, and not `get_config()`: that
 * one answers from a cache. A change locks the row before it compares, so it
 * counts no rows, which a site that logs its queries cannot do.
 *
 * @internal
 */
final readonly class MoodleRecurringTurnStore implements RecurringTurnStoreInterface
{
    private const string TABLE = 'config_plugins';

    private const string PREFIX = 'middag_turn_';

    public function __construct(private string $component, private ConnectionAdapterInterface $connection) {}

    public function get(string $id): ?string
    {
        global $DB;

        // In a transaction, a site with read replicas asks the primary.
        $transaction = $DB->start_delegated_transaction();
        $value = $DB->get_field(self::TABLE, 'value', $this->row($id));
        $transaction->allow_commit();

        return $value === false ? null : (string) $value;
    }

    public function swap(string $id, ?string $from, ?string $to): bool
    {
        if ($from === null) {
            return $to === null ? $this->get($id) === null : $this->create($id, $to);
        }

        return (bool) $this->connection->transaction(function () use ($id, $from, $to): bool {
            global $DB;

            if ($this->locked($id) !== $from) {
                return false;
            }

            if ($to === null) {
                $DB->delete_records(self::TABLE, $this->row($id));
            } elseif ($to !== $from) {
                $DB->set_field(self::TABLE, 'value', $to, $this->row($id));
            }

            return true;
        });
    }

    /**
     * The table has one row for each plugin and name, so of two processes one creates it.
     */
    private function create(string $id, string $value): bool
    {
        global $DB;

        try {
            $DB->insert_record(self::TABLE, $this->row($id) + ['value' => $value], false);
        } catch (dml_exception $exception) {
            if ($this->connection->transaction(fn (): ?string => $this->locked($id)) === null) {
                throw $exception;
            }

            return false;
        }

        return true;
    }

    /**
     * What is kept now, also when the transaction around began before it was
     * written, and nobody else changes it until the transaction ends.
     */
    private function locked(string $id): ?string
    {
        $row = $this->connection->fetch(
            'SELECT value FROM {' . self::TABLE . '} WHERE plugin = :plugin AND name = :name' . $this->connection->dialect()->lockClause('update'),
            $this->row($id),
        );

        return $row === null ? null : (string) $row['value'];
    }

    /**
     * @return array{plugin: string, name: string}
     */
    private function row(string $id): array
    {
        return ['plugin' => $this->component, 'name' => self::PREFIX . $id];
    }
}
