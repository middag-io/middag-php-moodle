<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * The recurring command of the fixture plugins: Moodle runs it at 03:15
 * every day through the plugin's projected scheduled task.
 */
#[RecurringCommand(cron: '15 3 * * *')]
final readonly class FixtureRecurringCommand implements CommandInterface
{
    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [];
    }

    public static function fromPayload(array $payload): static
    {
        return new self();
    }
}
