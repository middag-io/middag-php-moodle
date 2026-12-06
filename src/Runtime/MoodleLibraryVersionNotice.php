<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use core\lock\lock;
use core\lock\lock_config;
use core_cache\cache;
use core_cache\store;
use Middag\Framework\Kernel\Version\LibraryVersionMismatch;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The Moodle notice of the framework's library version guard, for one product.
 *
 * It stores each result of its product under its fingerprint in one entry of
 * a Moodle application cache (`<component>`, area `libraryversions`), read
 * and written under a Moodle lock, so a standing mismatch is logged once per
 * site and again only when its fingerprint changes or after a cache purge.
 * The record carries no directory. When it cannot store, it answers true once
 * per process for each fingerprint, logs the store failure at `warning` once,
 * and never throws. It never writes to Moodle's notification queue: the status
 * check of {@see MoodleLibraryVersionCheck} shows the results.
 *
 * @internal
 */
final class MoodleLibraryVersionNotice implements LibraryVersionNoticeInterface
{
    /** The cache area the product declares in its `db/caches.php`. */
    public const string AREA = 'libraryversions';

    private const string KEY = 'results';

    private const int LOCK_TIMEOUT = 5;

    /** @var array<string, true> the fingerprints answered while the store failed */
    private array $unstored = [];

    private bool $storeFailureLogged = false;

    public function __construct(
        private readonly string $component,
        private readonly LoggerInterface $logger,
    ) {}

    public function notify(LibraryVersionMismatch $mismatch): bool
    {
        $fingerprint = $mismatch->fingerprint();

        try {
            return $this->locked(function (cache $cache) use ($mismatch, $fingerprint): bool {
                $results = $this->read($cache);

                if (isset($results[$fingerprint])) {
                    return false;
                }

                $results[$fingerprint] = self::record($mismatch);
                $this->write($cache, $results);

                return true;
            });
        } catch (Throwable $throwable) {
            return $this->unstored($fingerprint, $throwable);
        }
    }

    /**
     * The stored results of the product, by fingerprint. A store that cannot
     * be read answers none.
     *
     * @return array<string, array{kind: string, product: string, package: ?string, expected: ?string, found: ?string, lower_product: ?string, reason: ?string}>
     */
    public function stored(): array
    {
        try {
            return $this->read($this->cache());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Remove stored results by fingerprint. A store failure is ignored: the
     * next render tries again.
     *
     * @param list<string> $fingerprints
     */
    public function forget(array $fingerprints): void
    {
        if ($fingerprints === []) {
            return;
        }

        try {
            $this->locked(function (cache $cache) use ($fingerprints): bool {
                $results = $this->read($cache);

                foreach ($fingerprints as $fingerprint) {
                    unset($results[$fingerprint]);
                }

                $this->write($cache, $results);

                return true;
            });
        } catch (Throwable) {
            // The stored results stay until the next render.
        }
    }

    /**
     * The stored form of a result: no directory, only names and versions.
     *
     * @return array{kind: string, product: string, package: ?string, expected: ?string, found: ?string, lower_product: ?string, reason: ?string}
     */
    public static function record(LibraryVersionMismatch $mismatch): array
    {
        return [
            'kind' => $mismatch->kind,
            'product' => $mismatch->product,
            'package' => $mismatch->package,
            'expected' => $mismatch->expected,
            'found' => $mismatch->found,
            'lower_product' => $mismatch->lowerProduct,
            'reason' => $mismatch->reason,
        ];
    }

    /**
     * @param callable(cache): bool $work
     */
    private function locked(callable $work): bool
    {
        $cache = $this->cache();
        $lock = lock_config::get_lock_factory($this->component)->get_lock(self::AREA, self::LOCK_TIMEOUT);

        if (!$lock instanceof lock) {
            throw new RuntimeException(sprintf('The lock of the library version results of %s is not available.', $this->component));
        }

        try {
            return $work($cache);
        } finally {
            $lock->release();
        }
    }

    private function cache(): cache
    {
        return cache::make_from_params(store::MODE_APPLICATION, $this->component, self::AREA);
    }

    /**
     * @return array<string, array{kind: string, product: string, package: ?string, expected: ?string, found: ?string, lower_product: ?string, reason: ?string}>
     */
    private function read(cache $cache): array
    {
        $stored = $cache->get(self::KEY);

        if (!\is_array($stored)) {
            return [];
        }

        $results = [];

        foreach ($stored as $fingerprint => $record) {
            if (\is_string($fingerprint) && \is_array($record) && \is_string($record['kind'] ?? null) && \is_string($record['product'] ?? null)) {
                $results[$fingerprint] = [
                    'kind' => $record['kind'],
                    'product' => $record['product'],
                    'package' => self::text($record['package'] ?? null),
                    'expected' => self::text($record['expected'] ?? null),
                    'found' => self::text($record['found'] ?? null),
                    'lower_product' => self::text($record['lower_product'] ?? null),
                    'reason' => self::text($record['reason'] ?? null),
                ];
            }
        }

        return $results;
    }

    /**
     * @param array<string, array<string, ?string>> $results
     */
    private function write(cache $cache, array $results): void
    {
        if ($cache->set(self::KEY, $results) === false) {
            throw new RuntimeException(sprintf('The application cache of %s did not store the library version results.', $this->component));
        }
    }

    private function unstored(string $fingerprint, Throwable $throwable): bool
    {
        if (!$this->storeFailureLogged) {
            $this->storeFailureLogged = true;

            try {
                $this->logger->warning('The library version results of {component} cannot be stored: {message}', [
                    'component' => $this->component,
                    'message' => $throwable->getMessage(),
                ]);
            } catch (Throwable) {
                // A failing logger never stops the product.
            }
        }

        if (isset($this->unstored[$fingerprint])) {
            return false;
        }

        $this->unstored[$fingerprint] = true;

        return true;
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }
}
