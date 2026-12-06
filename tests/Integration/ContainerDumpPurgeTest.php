<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Moodle's purge and the container dump, on the site's own
 * `$CFG->localcachedir`: a MUC-only purge keeps the dump, `purge_caches()`
 * with its default options removes it, and the next request compiles again.
 *
 * @internal
 */
#[CoversNothing]
final class ContainerDumpPurgeTest extends MoodleSiteTestCase
{
    #[Test]
    public function aFullPurgeRemovesTheDumpAndASelectiveOneKeepsIt(): void
    {
        global $CFG;

        $cache = new MoodleContainerCache('local_fixtureone', Environment::getEnvironment(), MoodleContainerCache::debug());
        $first = ContainerDumpClusterTest::node($CFG->localcachedir);
        self::assertSame($cache->path(), $first['path']);
        self::assertFileExists($cache->path());

        purge_caches(['muc' => true]);
        clearstatcache();
        self::assertFileExists($cache->path(), 'a purge without "other" removed the dump');

        purge_caches();
        clearstatcache();
        self::assertFileDoesNotExist($cache->path());

        $next = ContainerDumpClusterTest::node($CFG->localcachedir);
        self::assertTrue($next['compiled']);
        self::assertFileExists($cache->path());
    }
}
