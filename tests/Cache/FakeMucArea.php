<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cache;

use Closure;
use InvalidArgumentException;

/**
 * In-memory stand-in for a MUC area, shared by the adapter tests.
 *
 * It mimics `simpleKeys`: a key outside `[a-zA-Z0-9_]` is refused, as Moodle does.
 *
 * @internal
 */
final class FakeMucArea
{
    /** @var array<string, mixed> */
    public array $store = [];

    public int $purges = 0;

    public function get(string $key): mixed
    {
        $this->assertKey($key);

        return $this->store[$key] ?? false;
    }

    public function set(string $key, mixed $value): bool
    {
        $this->assertKey($key);
        $this->store[$key] = $value;

        return true;
    }

    public function delete(string $key): bool
    {
        $this->assertKey($key);
        unset($this->store[$key]);

        return true;
    }

    public function purge(): bool
    {
        ++$this->purges;
        $this->store = [];

        return true;
    }

    /**
     * @return Closure(string, string): self
     */
    public function factory(): Closure
    {
        return fn (): self => $this;
    }

    private function assertKey(string $key): void
    {
        if (1 !== preg_match('/^[a-zA-Z0-9_]+$/', $key)) {
            throw new InvalidArgumentException('Invalid simpleKeys key: ' . $key);
        }
    }
}
