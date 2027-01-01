<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Cache;

use coding_exception;
use core_cache\cache;
use core_cache\config;
use core_cache\disabled_cache;
use core_cache\factory;
use core_cache\store;
use Middag\Framework\Exception\MiddagInfrastructureException;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Psr\Cache\CacheItemInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\AbstractAdapter;
use Symfony\Component\Cache\CacheItem;
use Throwable;

/**
 * Symfony cache adapter backed by a Moodle MUC area.
 *
 * The consumer's composition root binds it as the cache service with its own
 * component and area; a library cannot declare a `db/caches.php` definition
 * for the area. There is no fallback to memory: an empty component or area,
 * or an area missing from the site's cache configuration, throws
 * {@see MoodleConfigurationException}. A cache that Moodle cannot open is a
 * failure like any other: nothing is found, nothing is kept, the log says it.
 *
 * - TTL is per item: the expiry is stored next to the value and the entry is
 *   discarded on read once it has passed. A lifetime of zero never expires.
 *   The definition's own `ttl` is not used.
 * - Ids are hashed into keys made of `[a-f0-9]`, so the area works with
 *   `simpleKeys` on or off.
 * - With an empty namespace `clear()` purges the whole area; with a namespace
 *   the adapter uses versioning, because other namespaces may share the area
 *   and a purge would clear them.
 * - Moodle does not say that a clearing failed, so the adapter looks. An entry
 *   that the store kept answers false, is told to the log and stops no other.
 *   An area that the store did not purge is a failure of the cache: nothing in
 *   it was free, and a reading of the source is better than an old value.
 *
 * - When the store of the area is not ready, Moodle gives another one and says
 *   nothing. A clearing answers false then: the old values come back with it.
 *
 * MDL-028 has the failures that it does not see.
 *
 * @api
 */
final class MoodleMucAdapter extends AbstractAdapter
{
    /**
     * The entry that a purge has to take out. The name of no entry of a pool has
     * parentheses, so the hash of none is this one.
     */
    private const string PROBE = 'doClear()';

    /** @var list<int|string> the keys of this call that the store kept */
    private array $kept = [];

    /** @var list<string> the stores of the area that were not ready when Moodle opened it */
    private array $absent = [];

    private bool $toldOfTheAbsent = false;

    /**
     * Resolved MUC area (a `core_cache\cache` loader), built on first use.
     *
     * @var null|cache
     */
    private ?object $area = null;

    /** Why Moodle could not open the area in this call of the pool. */
    private ?MiddagInfrastructureException $failure = null;

    /**
     * @param string              $component       Moodle frankenstyle component owning the area
     * @param string              $areaName        MUC area name
     * @param string              $namespace       Symfony pool namespace; empty for the whole area
     * @param int                 $defaultLifetime Default item lifetime in seconds; 0 for none
     * @param null|ClockInterface $clock           Time source for expiry; defaults to the system time
     *
     * @throws MoodleConfigurationException when the component or the area is empty
     */
    public function __construct(
        private readonly string $component,
        private readonly string $areaName,
        string $namespace = '',
        int $defaultLifetime = 0,
        private readonly ?ClockInterface $clock = null,
    ) {
        if ('' === $component || '' === $areaName) {
            throw new MoodleConfigurationException('MoodleMucAdapter needs a Moodle component and a MUC area; it never falls back to memory.');
        }

        parent::__construct($namespace, $defaultLifetime);

        if ('' !== $namespace) {
            $this->enableVersioning();
        }
    }

    // Symfony's pool methods catch and log what the do*() hooks throw, and count
    // the entry as absent. The entry points below look at the area first, so a
    // missing one surfaces as a configuration error instead of a silent miss. A
    // cache that Moodle cannot open is a failure of the hooks: the page goes on.

    public function hasItem(mixed $key): bool
    {
        $this->open();

        return parent::hasItem($key);
    }

    public function getItem(mixed $key): CacheItem
    {
        $this->open();

        return parent::getItem($key);
    }

    public function getItems(array $keys = []): iterable
    {
        $this->open();

        return parent::getItems($keys);
    }

    public function save(CacheItemInterface $item): bool
    {
        $this->open();

        return parent::save($item);
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->open();

        return parent::saveDeferred($item);
    }

    public function deleteItem(mixed $key): bool
    {
        $this->open();

        return parent::deleteItem($key);
    }

    /**
     * False when the store kept one of them: the others are cleared, and its old
     * value is still read, here and in the other processes.
     */
    public function deleteItems(array $keys): bool
    {
        $this->open();
        $this->kept = [];
        $deleted = parent::deleteItems($keys);

        $kept = $this->toldOfWhatWasKept();

        return !$this->isInAnotherStore() && !$kept && $deleted;
    }

    public function clear(string $prefix = ''): bool
    {
        $this->open();

        if ($this->area instanceof disabled_cache) {
            return $this->clearWhileOff($prefix);
        }

        $cleared = parent::clear($prefix);

        return !$this->isInAnotherStore() && $cleared;
    }

    public function commit(): bool
    {
        $this->open();

        return parent::commit();
    }

    protected function doFetch(array $ids): iterable
    {
        $values = [];

        foreach ($ids as $id) {
            $entry = $this->read((string) $id);

            if (null !== $entry) {
                $values[$id] = $entry[0];
            }
        }

        return $values;
    }

    protected function doHave(string $id): bool
    {
        return null !== $this->read($id);
    }

    protected function doClear(string $namespace): bool
    {
        // A namespaced pool is cleared by changing its version (see the
        // constructor); only an unnamespaced pool owns the whole area. A prefix
        // on a pool without namespace cannot be honoured, so it deletes nothing
        // and reports false, like Symfony's MemcachedAdapter.
        if ('' !== $namespace) {
            return false;
        }

        $this->purge();

        return true;
    }

    protected function doDelete(array $ids): bool
    {
        $area = $this->area();

        foreach ($ids as $key => $name) {
            $id = $this->key((string) $name);

            // Moodle answers false also for an entry that is not there.
            if ($area->delete($id) || false === $area->get($id)) {
                continue;
            }

            // Another process may have saved a new value since: it is lost, and is only computed again.
            if (!$area->set($id, self::expired())) {
                // With no name the keys are tried one by one, after a failure: the id has the key in it.
                $this->kept[] = is_int($key) ? $name : $key;
            }
        }

        return true;
    }

    protected function doSave(array $values, int $lifetime): array
    {
        $area = $this->area();
        $expires = $lifetime > 0 ? $this->now() + $lifetime : 0;
        $failed = [];

        foreach ($values as $id => $value) {
            if (!$area->set($this->key((string) $id), ['e' => $expires, 'v' => $value])) {
                $failed[] = $id;
            }
        }

        return $failed;
    }

    /**
     * Returns the stored value wrapped in a one-element list, or null when the
     * entry is absent or expired (so a stored `null` or `false` stays distinguishable).
     *
     * @return null|array{0: mixed}
     */
    private function read(string $id): ?array
    {
        $stored = $this->area()->get($this->key($id));

        if (!is_array($stored) || !array_key_exists('v', $stored)) {
            return null;
        }

        $expires = (int) ($stored['e'] ?? 0);

        if ($expires > 0 && $expires <= $this->now()) {
            $this->area()->delete($this->key($id));

            return null;
        }

        return [$stored['v']];
    }

    /**
     * With no exception: the guard of the framework would pause the whole pool for it.
     */
    private function toldOfWhatWasKept(): bool
    {
        foreach ($this->kept as $key) {
            CacheItem::log($this->logger, 'Failed to delete key "{key}": the store of Moodle kept the entry, and did not take another one in its place.', ['key' => $key, 'cache-adapter' => self::class]);
        }

        return [] !== $this->kept;
    }

    /**
     * Moodle answers true to every purge. So an entry is saved before, and the
     * purge has to take it out.
     *
     * @throws MiddagInfrastructureException when the store did not purge the area, or nothing says whether it did
     */
    private function purge(): void
    {
        $area = $this->area();
        $probe = $this->key(self::PROBE);
        $value = self::expired(bin2hex(random_bytes(8)));
        $failure = null;

        try {
            $saved = $area->set($probe, $value);
        } catch (Throwable $failure) {
            // The purge is still worth a try.
            $saved = false;
        }

        $purged = $area->purge();

        if ($saved && $purged && $area->get($probe) !== $value) {
            return;
        }

        $area->delete($probe);

        $message = $saved ? 'The store of the MUC area "%s/%s" kept its entries.' : 'The store of the MUC area "%s/%s" took no entry, so nothing says whether it was purged.';

        throw new MiddagInfrastructureException(sprintf($message, $this->component, $this->areaName) . ($failure instanceof Throwable ? ' ' . $failure->getMessage() : ''), 0, $failure);
    }

    /**
     * An entry that counts as absent: its end was in 1970.
     *
     * @return array{e: int, v: null|string}
     */
    private static function expired(?string $value = null): array
    {
        return ['e' => 1, 'v' => $value];
    }

    private function key(string $id): string
    {
        return hash('sha256', $id);
    }

    private function now(): int
    {
        return $this->clock instanceof ClockInterface ? $this->clock->now()->getTimestamp() : time();
    }

    /**
     * Opens the area for one call of the pool, and keeps a failure of Moodle for
     * the hooks, so the call does not wait for the same failure twice.
     *
     * @throws MoodleConfigurationException when the site does not declare the area
     */
    private function open(): void
    {
        $this->failure = null;

        try {
            $this->area();
        } catch (MoodleConfigurationException $configurationException) {
            throw $configurationException;
        } catch (MiddagInfrastructureException $failure) {
            $this->failure = $failure;
        }
    }

    /**
     * @return cache
     *
     * @throws MiddagInfrastructureException when Moodle cannot open the cache
     * @throws MoodleConfigurationException  when the site does not declare the area
     */
    private function area(): object
    {
        if (null !== $this->area) {
            return $this->area;
        }

        if ($this->failure instanceof MiddagInfrastructureException) {
            throw $this->failure;
        }

        try {
            $area = cache::make($this->component, $this->areaName);

            // make() answers an application or session cache for a declared
            // area; anything else does not satisfy the cache contract.
            if (!$area instanceof cache) {
                throw new MoodleConfigurationException(sprintf('MUC area "%s/%s" is not a cache.', $this->component, $this->areaName));
            }
        } catch (MoodleConfigurationException $configurationException) {
            throw $configurationException;
        } catch (Throwable $throwable) {
            $message = sprintf('MUC area "%s/%s" is not available: %s', $this->component, $this->areaName, $throwable->getMessage());

            // Moodle says a missing area with a coding exception, and some failures of a store too.
            throw $throwable instanceof coding_exception && !$this->isDeclared()
                ? new MoodleConfigurationException($message, 0, $throwable)
                : new MiddagInfrastructureException($message, 0, $throwable);
        }

        $this->absent = $this->absentStores();

        return $this->area = $area;
    }

    /**
     * The stores that the site has for the area and that Moodle did not open,
     * because they are not ready, such as a Redis server that is down.
     *
     * It is asked once, when Moodle gives the area. It is no failure when Moodle
     * turned the stores off, as in an upgrade, nor when this PHP cannot use the
     * store at all, as APCu on the command line. Another factory has its own rules.
     *
     * @return list<string>
     */
    private function absentStores(): array
    {
        try {
            $factory = factory::instance();

            if ($factory::class !== factory::class || $factory->is_initialising() || $factory->stores_disabled()) {
                return [];
            }

            $definition = $factory->create_definition($this->component, $this->areaName);
            $stores = $factory->create_config_instance()->get_stores_for_definition($definition);

            foreach ($factory->get_store_instances_in_use($definition) as $store) {
                unset($stores[$store->my_name()]);
            }

            $absent = [];

            // The stubs of Moodle say that they are objects. They are the rows of the configuration.
            /** @var array<string, array{class: class-string<store>}> $rows */
            $rows = $stores;

            foreach ($rows as $name => $row) {
                if ($row['class']::are_requirements_met() && $row['class']::is_supported_mode($definition->get_mode())) {
                    $absent[] = $name;
                }
            }

            return $absent;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Moodle turned the cache off, as in an install or an upgrade: nothing is
     * there to clear, and only what this pool did not save yet goes.
     */
    private function clearWhileOff(string $prefix): bool
    {
        $logger = $this->logger;
        $this->logger = new NullLogger();

        try {
            parent::clear($prefix);
        } finally {
            $this->logger = $logger;
        }

        return true;
    }

    /**
     * With no exception: what Moodle gave in its place answers, and the pool goes on with it.
     */
    private function isInAnotherStore(): bool
    {
        if ([] !== $this->absent && !$this->toldOfTheAbsent) {
            $this->toldOfTheAbsent = true;
            CacheItem::log($this->logger, 'The MUC area "{area}" is in the store "{store}", which is not ready, and Moodle gave another one. What is cleared now may come back with it.', ['area' => $this->component . '/' . $this->areaName, 'store' => implode('", "', $this->absent), 'cache-adapter' => self::class]);
        }

        return [] !== $this->absent;
    }

    /**
     * Whether the site declares the area. One that cannot say it has a cache that
     * is broken, and not a plugin that is wrong.
     */
    private function isDeclared(): bool
    {
        try {
            return config::instance()->get_definition_by_id($this->component . '/' . $this->areaName) !== false;
        } catch (Throwable) {
            return true;
        }
    }
}
