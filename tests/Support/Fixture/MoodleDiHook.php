<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support\Fixture;

use Closure;
use RuntimeException;

/**
 * Stands in for `\core\hook\di_configuration` and Moodle's container:
 * add_definition() keeps the factory, get() resolves it once and keeps the
 * service, the way Moodle's PHP-DI builder does.
 */
final class MoodleDiHook
{
    /** @var array<string, Closure(): object> */
    public array $definitions = [];

    /** @var array<string, object> */
    private array $resolved = [];

    public function add_definition(string $id, Closure $factory): void
    {
        $this->definitions[$id] = $factory;
    }

    public function get(string $id): object
    {
        if (!isset($this->definitions[$id])) {
            throw new RuntimeException(sprintf('No entry "%s" in the container.', $id));
        }

        return $this->resolved[$id] ??= ($this->definitions[$id])();
    }
}
