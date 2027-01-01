<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use cache;
use cache_helper;
use Closure;
use Middag\Framework\Cache\CacheBindings;
use Middag\Framework\Cache\Internal\FailurePause;
use Middag\Framework\Cache\Internal\GuardedPool;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Integration\Fixture\HoldsTheFilesOfACache;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\ReadsTheCacheInAnotherProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use ReflectionClassConstant;
use Stringable;
use Symfony\Component\Clock\MockClock;
use Throwable;

/**
 * The file store of Moodle does not delete what it is asked to, and another
 * process of the site says what is left.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class CacheThatTheStoreKeptTest extends MoodleSiteTestCase
{
    use HoldsTheFilesOfACache;

    use ReadsTheCacheInAnotherProcess;

    /** @var list<array{string, array<string, mixed>}> */
    private array $log = [];

    protected function tearDown(): void
    {
        $this->letTheFilesGo();
        cache::make('local_fixtureone', 'app')->purge();
        parent::tearDown();
    }

    #[Test]
    public function anEntryThatIsKeptAnswersFalseAndStopsNoOther(): void
    {
        $adapter = $this->adapterWith(['kept', 'free', 'another']);
        $clock = new MockClock();
        $pool = GuardedPool::over($adapter, new FailurePause(clock: $clock));
        $this->holdTheFileOf($adapter, 'kept');

        self::assertFalse($pool->deleteItem('kept'));
        self::assertTrue($pool->deleteItem('free'));
        self::assertFalse($pool->deleteItems(['another', 'kept']));
        self::assertSame(['old', null, null], self::inAnotherProcess('kept', 'free', 'another'));
        self::assertTrue($pool->save($pool->getItem('free')->set('new')), 'the cache goes on');
        self::assertSame(['new'], self::inAnotherProcess('free'));

        foreach ($this->log as [$message, $context]) {
            self::assertStringStartsWith('Failed to delete key "{key}": the store of Moodle kept the entry', $message);
            self::assertSame('kept', $context['key']);
            self::assertArrayNotHasKey('exception', $context, 'an exception pauses the whole pool');
        }

        self::assertNotSame([], $this->log);
        $this->letTheFilesGo();
        $clock->sleep(CacheBindings::DEFAULT_FAILURE_PAUSE + 1);
        self::assertTrue($pool->deleteItem('another'), 'the next clearing tries the kept one again');
        self::assertSame([null], self::inAnotherProcess('kept'));
    }

    #[Test]
    public function anEntryThatIsNotThereIsNoFailure(): void
    {
        $adapter = $this->adapterWith([]);

        self::assertTrue($adapter->deleteItem('never_saved'));
        self::assertTrue($adapter->deleteItems(['never_saved', 'and_another']));
        self::assertSame([], $this->log);
    }

    #[Test]
    public function anAreaThatIsKeptAnswersFalseWithTheCause(): void
    {
        $adapter = $this->adapterWith(['one', 'two']);
        $this->holdTheFilesOf(cache::make('local_fixtureone', 'app'));

        self::assertFalse($adapter->clear());
        self::assertSame(['old', 'old'], self::inAnotherProcess('one', 'two'));
        self::assertCount(1, $this->log);
        self::assertStringContainsString('"local_fixtureone/app" took no entry', $this->log[0][0]);
        self::assertInstanceOf(Throwable::class, $this->log[0][1]['exception'] ?? null, 'the guard pauses the pool for it');

        $this->letTheFilesGo();
        self::assertTrue($adapter->clear());
        self::assertSame([null, null], self::inAnotherProcess('one', 'two'));
        self::assertFalse($this->probe(), 'nothing of the check is left');
    }

    /**
     * What the button of the administration does goes by no adapter.
     */
    #[Test]
    public function thePurgeOfTheAdministratorTakesEverythingOut(): void
    {
        foreach ([static fn () => cache_helper::purge_by_definition('local_fixtureone', 'app'), static fn () => purge_all_caches()] as $purge) {
            $this->adapterWith(['one', 'two']);
            self::assertSame(['old', 'old'], self::inAnotherProcess('one', 'two'));
            $purge();
            self::assertSame([null, null], self::inAnotherProcess('one', 'two'));
            self::assertFalse($this->probe());
        }

        self::assertSame([], $this->log);
    }

    private function probe(): mixed
    {
        return cache::make('local_fixtureone', 'app')->get(hash('sha256', (string) (new ReflectionClassConstant(MoodleMucAdapter::class, 'PROBE'))->getValue()));
    }

    /**
     * @param list<string> $keys
     */
    private function adapterWith(array $keys): MoodleMucAdapter
    {
        $keep = function (string $message, array $context): void {
            $this->log[] = [$message, $context];
        };
        $adapter = new MoodleMucAdapter('local_fixtureone', 'app');
        $adapter->setLogger(new class($keep) extends AbstractLogger {
            public function __construct(private readonly Closure $keep) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                ($this->keep)((string) $message, $context);
            }
        });

        foreach ($keys as $key) {
            self::assertTrue($adapter->save($adapter->getItem($key)->set('old')));
        }

        return $adapter;
    }
}
