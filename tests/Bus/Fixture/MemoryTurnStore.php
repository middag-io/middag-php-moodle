<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Bus\Contract\RecurringTurnStoreInterface;

/**
 * The turns of the queued runs, in the memory of the test.
 *
 * @internal
 */
final class MemoryTurnStore implements RecurringTurnStoreInterface
{
    /** @var array<string, string> */
    public static array $turns = [];

    public function get(string $id): ?string
    {
        return self::$turns[$id] ?? null;
    }

    public function swap(string $id, ?string $from, ?string $to): bool
    {
        if ($this->get($id) !== $from) {
            return false;
        }

        self::$turns = array_filter([$id => $to] + self::$turns, is_string(...));

        return true;
    }
}
