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

/**
 * Counts the runs of the recurring command in the product's plugin config.
 */
final readonly class FixtureRecurringCommandHandler
{
    public function __construct(private string $component) {}

    public function __invoke(FixtureRecurringCommand $command): void
    {
        set_config('recurring_runs', (int) get_config($this->component, 'recurring_runs') + 1, $this->component);
    }
}
