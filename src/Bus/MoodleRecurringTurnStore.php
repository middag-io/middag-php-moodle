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
 * one answers from a cache.
 *
 * @internal
 */
final readonly class MoodleRecurringTurnStore implements RecurringTurnStoreInterface
{
    private const string TABLE = 'config_plugins';

    private const string PREFIX = 'middag_turn_';

    private const string ROW = 'plugin = :plugin AND name = :name';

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
        // MySQL counts no row for a value that stays the same.
        if ($from === $to) {
            return $this->get($id) === $from;
        }

        if ($from === null) {
            return $this->create($id, (string) $to);
        }

        global $DB;

        $same = self::ROW . ' AND ' . $DB->sql_equal($DB->sql_compare_text('value', 4000), ':kept');
        $params = $this->row($id) + ['kept' => $from];

        return $to === null
            ? $this->connection->execute('DELETE FROM {' . self::TABLE . '} WHERE ' . $same, $params) === 1
            : $this->connection->execute('UPDATE {' . self::TABLE . '} SET value = :next WHERE ' . $same, ['next' => $to] + $params) === 1;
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
            if ($this->get($id) === null) {
                throw $exception;
            }

            return false;
        }

        return true;
    }

    /**
     * @return array{plugin: string, name: string}
     */
    private function row(string $id): array
    {
        return ['plugin' => $this->component, 'name' => self::PREFIX . $id];
    }
}
