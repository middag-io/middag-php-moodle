<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Support;

use Closure;
use core_cache\cache as moodle_cache;
use Exception;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Shared\Util\Debug;
use moodle_database;

/**
 * Cache utility wrapper for Moodle's Cache API.
 *
 * This class centralizes access to Moodle cache to protect the codebase from
 * future architectural changes. All interactions with cache should go through
 * this class to provide a stable, safe API layer.
 *
 * Inside a transaction the cache is not read, because what is there may be of
 * before it: every read is a miss. What is stored or deleted waits for the
 * commit, in the order of the calls, and is dropped when the transaction is
 * undone. In a transaction opened directly on `$DB`, whose end the library does
 * not see, a value is not stored: the entry is deleted, now.
 *
 * @api
 */
final class CacheSupport
{
    /** @var string Default cache area name for this plugin. */
    public const string DEFAULT_CACHE = 'default';

    /**
     * Creates a Moodle cache loader instance for the given area.
     *
     * @param string $component Plugin component (frankenstyle)
     * @param string $area      cache area name defined in db/caches.php
     *
     * @return null|moodle_cache Moodle cache instance or null on failure
     */
    public static function make(string $component, string $area = self::DEFAULT_CACHE): ?moodle_cache
    {
        try {
            $cache = moodle_cache::make($component, $area);

            // make() answers an application or session cache; a store would
            // not satisfy the cache contract this method promises.
            return $cache instanceof moodle_cache ? $cache : null;
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return null;
        }
    }

    /**
     * Resolves a value via callback and stores it in cache if missing.
     *
     * This method simplifies the common pattern of reading from cache and, if
     * missing, resolving the value via callback and storing it.
     *
     * Note: Moodle Cache API does not support per-item TTL at this level; if you
     * need expiration control, use definitions in db/caches.php or invalidation
     * mechanics via keys/versions.
     *
     * @param string   $component the plugin component, such as `local_example`
     * @param string   $key       cache key
     * @param callable $resolver  callback that returns the value when not cached
     * @param string   $area      cache area
     *
     * @return mixed value from cache or resolved via callback; a cache that is off
     *               or failing only means that the callback runs
     */
    public static function getOrSet(string $component, string $key, callable $resolver, string $area = self::DEFAULT_CACHE): mixed
    {
        if (self::isInATransaction()) {
            return $resolver();
        }

        $cache = null;

        try {
            $cache = self::make($component, $area);

            // core_cache\cache::get() returns false for BOTH a miss and a
            // genuinely stored false, so a `!== false` hit test would re-run
            // the resolver forever for any falsy result (e.g. a feature flag).
            // Use has() to tell a real miss from a stored falsy value.
            if ($cache instanceof moodle_cache && $cache->has($key)) {
                return $cache->get($key);
            }
        } catch (Exception $exception) {
            Debug::traceException($exception);
            $cache = null;
        }

        // Outside the try: the error of the work is of whoever asked, and a
        // cache that is off does not stop the work (CAC-10, CAC-12).
        $value = $resolver();

        try {
            $cache?->set($key, $value);
        } catch (Exception $exception) {
            Debug::traceException($exception);
        }

        return $value;
    }

    /**
     * Retrieves a value from the cache.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param string $key       cache key
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return mixed returns the cached value, null if not found, or false on error
     */
    public static function get(string $component, string $key, string $area = self::DEFAULT_CACHE): mixed
    {
        if (self::isInATransaction()) {
            return false;
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->get($key);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Stores a value into the cache.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param string $key       cache key
     * @param mixed  $value     serializable value to store
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool True on success, false otherwise; inside a transaction, true
     */
    public static function set(string $component, string $key, mixed $value, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::endIsSeen()) {
            return self::afterCommit(static fn (): bool => self::set($component, $key, $value, $area));
        }

        if (self::isInATransaction()) {
            return self::delete($component, $key, $area);
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->set($key, $value);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Checks if a key exists in the cache.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param string $key       cache key
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool True if exists, false otherwise (including on error)
     */
    public static function has(string $component, string $key, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::isInATransaction()) {
            return false;
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->has($key);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Deletes a key from the cache.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param string $key       cache key
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool True on success, false otherwise
     */
    public static function delete(string $component, string $key, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::endIsSeen()) {
            return self::afterCommit(static fn (): bool => self::delete($component, $key, $area));
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->delete($key);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Deletes multiple keys from the cache at once.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param array  $keys      list of cache keys
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool true only when EVERY key was deleted — delete_many()
     *              reports the count actually processed, and a partial
     *              backend failure must not read as success
     */
    public static function deleteMany(string $component, array $keys, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::endIsSeen()) {
            return self::afterCommit(static fn (): bool => self::deleteMany($component, $keys, $area));
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->delete_many($keys) === count($keys);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Fetches multiple keys from the cache in a single call.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param array  $keys      list of keys to fetch
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return array|false associative array with EVERY requested key present, a value of
     *                     false marking a miss (core_cache\cache::get_many() contract — missing
     *                     keys are NOT omitted); false only if the whole operation errored
     */
    public static function getMany(string $component, array $keys, string $area = self::DEFAULT_CACHE): array|false
    {
        if (self::isInATransaction()) {
            return array_fill_keys($keys, false);
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            return $cache->get_many($keys);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Stores multiple key/value pairs into the cache.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param array  $keyvalues associative array of key => value
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool true only when EVERY entry was stored (see deleteMany())
     */
    public static function setMany(string $component, array $keyvalues, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::endIsSeen()) {
            return self::afterCommit(static fn (): bool => self::setMany($component, $keyvalues, $area));
        }

        if (self::isInATransaction()) {
            return self::deleteMany($component, array_keys($keyvalues), $area);
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }

            // set_many() reports how many entries were actually stored; a
            // partial backend failure must not read as success.
            return $cache->set_many($keyvalues) === count($keyvalues);
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    /**
     * Purges all entries in the given cache area.
     *
     * @param string $component the plugin component, such as `local_example`
     * @param string $area      Cache area. Defaults to self::DEFAULT_CACHE.
     *
     * @return bool True on success, false otherwise
     */
    public static function purge(string $component, string $area = self::DEFAULT_CACHE): bool
    {
        if (self::endIsSeen()) {
            return self::afterCommit(static fn (): bool => self::purge($component, $area));
        }

        try {
            $cache = self::make($component, $area);
            if (!$cache instanceof moodle_cache) {
                return false;
            }
            $cache->purge();

            return true;
        } catch (Exception $exception) {
            Debug::traceException($exception);

            return false;
        }
    }

    private static function isInATransaction(): bool
    {
        global $DB;

        return $DB instanceof moodle_database && (AfterCommit::queue($DB)->isOpen() || $DB->is_transaction_started());
    }

    /**
     * Whether a transaction is open and the library sees how it ends.
     */
    private static function endIsSeen(): bool
    {
        global $DB;

        return $DB instanceof moodle_database && AfterCommit::queue($DB)->isOpen();
    }

    /**
     * Before the work of the application that waits for the same commit, which
     * may read the cache.
     *
     * @param Closure(): bool $work
     */
    private static function afterCommit(Closure $work): bool
    {
        global $DB;

        AfterCommit::queue($DB)->addFirst(static function () use ($work): void {
            $work();
        });

        return true;
    }
}
