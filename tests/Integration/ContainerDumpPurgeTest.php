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

        // The path as a request of the site computes it.
        $path = ContainerDumpClusterTest::node($CFG->localcachedir)['path'];
        self::assertFileExists($path);

        purge_caches(['muc' => true]);
        clearstatcache();
        self::assertFileExists($path, 'a purge without "other" removed the dump');

        purge_caches();
        clearstatcache();
        self::assertFileDoesNotExist($path);

        $next = ContainerDumpClusterTest::node($CFG->localcachedir);
        self::assertTrue($next['compiled']);
        self::assertSame($path, $next['path']);
        self::assertFileExists($path);
    }
}
