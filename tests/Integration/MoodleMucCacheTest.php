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
use cache_factory;
use local_fixtureone\app\Kernel as FixtureOne;
use local_fixturetwo\app\Kernel as FixtureTwo;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;

/**
 * The cache.app service of a plugin writes to the MUC area its plugin
 * declares in db/caches.php, and the other plugin's area never sees it.
 *
 * @internal
 */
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
    public function anItemLivesInTheDeclaredAreaOfItsPluginOnly(): void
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

    /**
     * The file with which Moodle opens its caches is broken: whoever reads the
     * plugin's cache does the work, and an area that nobody declared still says so.
     */
    #[Test]
    public function aCacheThatMoodleCannotOpenDoesNotStopWhoReadsIt(): void
    {
        global $CFG;

        $pool = new MoodleMucAdapter('local_fixtureone', 'app');
        $pool->setLogger(new NullLogger());
        $file = $CFG->dataroot . '/muc/config.php';
        $good = (string) file_get_contents($file);
        cache_factory::reset();

        try {
            file_put_contents($file, "<?php\n\$configuration = 'broken';\n");
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($file, true);
            }

            self::assertSame('done', $pool->get(self::KEY, static fn (): string => 'done'));
            self::assertFalse($pool->hasItem(self::KEY));
        } finally {
            file_put_contents($file, $good);
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($file, true);
            }
            cache_factory::reset();
        }

        self::assertTrue($pool->save($pool->getItem(self::KEY)->set('kept')));

        $this->expectException(MoodleConfigurationException::class);
        (new MoodleMucAdapter('local_fixtureone', 'nobody_declared_it'))->hasItem(self::KEY);
    }
}
