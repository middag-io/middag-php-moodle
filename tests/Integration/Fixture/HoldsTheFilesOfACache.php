<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use cache;
use cachestore_file;
use Middag\Moodle\Cache\MoodleMucAdapter;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The folders of the file store of Moodle take no change, as when another user
 * of the system made them: the files are read, and not deleted nor written.
 */
trait HoldsTheFilesOfACache
{
    /** @var array<string, int> */
    private array $folders = [];

    /** The folder of one entry, and of no other one of the test. */
    private function holdTheFileOf(MoodleMucAdapter $adapter, string $key): void
    {
        $id = (new ReflectionMethod($adapter, 'getId'))->invoke($adapter, $key);
        $area = (new ReflectionProperty($adapter, 'area'))->getValue($adapter);
        self::assertInstanceOf(cache::class, $area);
        $store = $this->fileStoreOf($area);
        $name = (new ReflectionMethod($area, 'parse_key'))->invoke($area, hash('sha256', $id));
        $file = (new ReflectionMethod($store, 'file_path_for_key'))->invoke($store, $name);
        self::assertFileExists($file);
        $this->holdFolder(dirname($file));
    }

    private function holdTheFilesOf(cache $area): void
    {
        $path = (new ReflectionProperty(cachestore_file::class, 'path'))->getValue($this->fileStoreOf($area));

        foreach (glob($path . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $this->holdFolder($folder);
        }

        $this->holdFolder($path);
    }

    private function letTheFilesGo(): void
    {
        // The folder of the area comes last, and has to open first.
        foreach (array_reverse($this->folders) as $folder => $mode) {
            chmod($folder, $mode);
        }

        $this->folders = [];
    }

    private function holdFolder(string $folder): void
    {
        $this->folders[$folder] = fileperms($folder) & 0o7777;
        chmod($folder, 0o555);
        clearstatcache();
        self::assertFalse(is_writable($folder), 'The suite runs as a user that no permission stops, such as root.');
    }

    private function fileStoreOf(cache $area): cachestore_file
    {
        $store = (new ReflectionProperty(cache::class, 'store'))->getValue($area);
        self::assertInstanceOf(cachestore_file::class, $store);

        return $store;
    }
}
