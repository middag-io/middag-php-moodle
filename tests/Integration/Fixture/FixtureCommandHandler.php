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
 * Records each run of a fixture command in the product's plugin config, so a
 * test in another process reads which user it ran as and how many times.
 */
final readonly class FixtureCommandHandler
{
    public function __construct(private string $component) {}

    public function __invoke(FixtureCommand $command): void
    {
        global $USER;

        $previous = self::runs($this->component, $command->marker);
        $previous[] = (int) ($USER->id ?? 0);
        set_config('run_' . $command->marker, json_encode($previous, JSON_THROW_ON_ERROR), $this->component);
    }

    /**
     * The user ids of every run of the marker, in order.
     *
     * @return list<int>
     */
    public static function runs(string $component, string $marker): array
    {
        global $DB;

        // Read the table, not get_config(): cron writes in another process,
        // and this process keeps the plugin config it already cached.
        $value = $DB->get_field('config_plugins', 'value', ['plugin' => $component, 'name' => 'run_' . $marker]);
        $runs = is_string($value) ? json_decode($value, true) : [];

        return is_array($runs) ? array_values(array_map('intval', $runs)) : [];
    }
}
