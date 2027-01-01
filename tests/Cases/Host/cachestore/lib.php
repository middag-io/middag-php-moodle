<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

require_once $GLOBALS['CFG']->dirroot . '/local/cases/vendor/autoload.php';

use core_cache\definition;
use core_cache\store;
use Middag\Framework\Tests\Cases\Cache\App\src\Store as Server;

/**
 * The server of the cases as a store of Moodle, so that a test can take it down,
 * fill it and look inside. Everything over it is the cache of Moodle.
 */
class cachestore_cases extends store
{
    private ?string $prefix = null;

    public function __construct(private readonly mixed $name, array $configuration = []) {}

    public static function get_supported_features(array $configuration = []): int
    {
        return self::SUPPORTS_DATA_GUARANTEE;
    }

    public static function get_supported_modes(array $configuration = []): int
    {
        return self::MODE_APPLICATION;
    }

    public static function are_requirements_met(): bool
    {
        return true;
    }

    public static function is_supported_mode($mode): bool
    {
        return $mode === self::MODE_APPLICATION;
    }

    public static function initialise_test_instance(definition $definition): self
    {
        $store = new self('test');
        $store->initialise($definition);

        return $store;
    }

    public static function unit_test_configuration(): array
    {
        return [];
    }

    public function my_name(): string
    {
        return (string) $this->name;
    }

    public function initialise(definition $definition): bool
    {
        $this->prefix = $definition->get_id() . '|';

        return true;
    }

    public function is_initialised(): bool
    {
        return $this->prefix !== null;
    }

    public function is_ready(): bool
    {
        return true;
    }

    public function get($key): mixed
    {
        $value = Server::get($this->prefix . $key);

        return $value === null ? false : unserialize($value);
    }

    public function get_many($keys): array
    {
        return array_combine($keys, array_map($this->get(...), $keys));
    }

    public function set($key, $data): bool
    {
        Server::set($this->prefix . $key, serialize($data), 0);

        return true;
    }

    public function set_many(array $keyvaluearray): int
    {
        array_map(fn (array $pair): bool => $this->set($pair['key'], $pair['value']), $keyvaluearray);

        return count($keyvaluearray);
    }

    public function delete($key): bool
    {
        return $this->delete_many([$key]) === 1;
    }

    public function delete_many(array $keys): int
    {
        Server::answer();
        $before = count(Server::$entries);
        Server::$entries = array_diff_key(Server::$entries, array_flip(array_map(fn (mixed $key): string => $this->prefix . $key, $keys)));

        return $before - count(Server::$entries);
    }

    public function purge(): bool
    {
        Server::answer();
        Server::$entries = array_filter(Server::$entries, fn (string $id): bool => !str_starts_with($id, (string) $this->prefix), ARRAY_FILTER_USE_KEY);

        return true;
    }

    public function instance_deleted(): void
    {
        $this->purge();
    }
}
