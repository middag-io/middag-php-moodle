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

use cache;
use local_fixtureone\app\Kernel as FixtureOne;
use local_fixturetwo\app\Kernel as FixtureTwo;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The cache.app service of a product writes to the MUC area its plugin
 * declares in db/caches.php, and the other product's area never sees it.
 *
 * @internal
 */
#[CoversNothing]
final class MoodleMucCacheTest extends MoodleSiteTestCase
{
    private const string KEY = 'integration_item';

    protected function tearDown(): void
    {
        cache::make('local_fixtureone', 'app')->purge();
        cache::make('local_fixturetwo', 'app')->purge();
        parent::tearDown();
    }

    #[Test]
    public function anItemLivesInTheDeclaredAreaOfItsProductOnly(): void
    {
        $one = FixtureOne::get('cache.app');
        $two = FixtureTwo::get('cache.app');
        self::assertInstanceOf(MoodleMucAdapter::class, $one);
        self::assertInstanceOf(CacheItemPoolInterface::class, $two);

        $value = bin2hex(random_bytes(8));
        self::assertTrue($one->save($one->getItem(self::KEY)->set($value)));

        self::assertSame($value, $one->getItem(self::KEY)->get());
        self::assertFalse($two->hasItem(self::KEY));

        // Purging the declared MUC area removes the item: the pool stores
        // nothing of its own outside Moodle's cache.
        cache::make('local_fixtureone', 'app')->purge();
        self::assertFalse($one->hasItem(self::KEY));
    }
}
