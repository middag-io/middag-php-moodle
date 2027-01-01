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
use cache_factory;
use Closure;
use core_cache\config_writer;
use core_cache\factory;
use core_cache\store;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\ReadsTheCacheInAnotherProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Redis;
use Stringable;

/**
 * The area of the plugin in the Redis store of Moodle, as the administrator
 * puts it there, on the server of MIDDAG_REDIS (host:port).
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class CacheOnRedisTest extends MoodleSiteTestCase
{
    use ReadsTheCacheInAnotherProcess;

    private const string STORE = 'middag_integration';

    private Redis $server;

    /** @var array<string, int|string> */
    private array $store = [];

    /** @var list<string> */
    private array $log = [];

    /** @var array<int, list<string>> */
    private array $modes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $address = (string) getenv('MIDDAG_REDIS');
        self::assertMatchesRegularExpression('/^[^:]+:\d+$/', $address, 'MIDDAG_REDIS names a Redis server of the tests only, as host:port.');
        [$host, $port] = explode(':', $address);
        $this->server = new Redis();
        $this->server->connect($host, (int) $port);

        $this->store = ['server' => $address, 'prefix' => 'it_' . bin2hex(random_bytes(4)) . '_', 'serializer' => Redis::SERIALIZER_PHP];
        $config = config_writer::instance();
        $config->add_store_instance(self::STORE, 'redis', $this->store);
        $config->set_definition_mappings('local_fixtureone/app', [self::STORE]);
        cache_factory::reset();
    }

    protected function tearDown(): void
    {
        $this->server->rawCommand('REPLICAOF', 'NO', 'ONE');
        $this->serverComesBack();
        cache::make('local_fixtureone', 'app')->purge();
        $config = config_writer::instance();
        $config->set_definition_mappings('local_fixtureone/app', []);

        if ($this->modes !== []) {
            $config->set_mode_mappings($this->modes);
        }

        $config->delete_store_instance(self::STORE);
        // The other areas of Moodle are there too while it is the store of the mode.
        $this->server->del($this->server->keys($this->store['prefix'] . '*'));
        cache_factory::reset();
        parent::tearDown();
    }

    #[Test]
    public function whatIsClearedIsGoneForTheOthers(): void
    {
        $adapter = $this->adapterWith(['one', 'two', 'three']);
        self::assertSame(['old', 'old', 'old'], self::inAnotherProcess('one', 'two', 'three'));

        self::assertTrue($adapter->deleteItem('one'));
        self::assertTrue($adapter->deleteItem('one'), 'an entry that is gone is no failure');
        self::assertSame([null, 'old', 'old'], self::inAnotherProcess('one', 'two', 'three'));

        self::assertTrue($adapter->clear());
        self::assertSame([null, null], self::inAnotherProcess('two', 'three'));
        self::assertSame([], $this->server->keys($this->store['prefix'] . '*'), 'nothing of the check is left');
    }

    /**
     * A server that only reads, as one that became a copy of another.
     */
    #[Test]
    public function aServerThatKeepsTheEntriesAnswersFalse(): void
    {
        $adapter = $this->adapterWith(['one', 'two']);
        $this->server->rawCommand('REPLICAOF', '127.0.0.1', '1');

        self::assertFalse($adapter->deleteItem('one'));
        self::assertFalse($adapter->clear());
        self::assertSame(['old', 'old'], self::inAnotherProcess('one', 'two'));

        $this->server->rawCommand('REPLICAOF', 'NO', 'ONE');
        self::assertTrue($adapter->clear());
        self::assertSame([null, null], self::inAnotherProcess('one', 'two'));
    }

    /**
     * Moodle gives its file store to who starts while the server is down.
     *
     * @param list<string> $stores the stores of the area; none for the one of the mode
     */
    #[Test]
    #[DataProvider('mappings')]
    public function aServerThatWasDownFromTheStartAnswersFalse(array $stores, bool $isDefault): void
    {
        $this->map($stores, $isDefault);
        $this->adapterWith(['one', 'two']);
        $this->serverStops();

        foreach (['', 'plugin'] as $namespace) {
            $this->log = [];
            $adapter = $this->adapterWith([], $namespace);
            self::assertFalse($adapter->deleteItem('one'));
            self::assertFalse($adapter->clear());
            self::assertCount(1, $this->log, implode("\n", $this->log));
            self::assertStringContainsString('which is not ready', $this->log[0]);
            self::assertTrue($adapter->save($adapter->getItem('new')->set('x')), 'the pool goes on with what Moodle gave');
        }

        $this->serverComesBack();
        self::assertSame(['old', 'old'], self::inAnotherProcess('one', 'two'));
        self::assertTrue($this->adapterWith([])->clear());
        self::assertSame([null, null], self::inAnotherProcess('one', 'two'));
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function mappings(): iterable
    {
        yield 'the area is in Redis' => [[self::STORE], false];

        yield 'Redis is the store of the mode' => [[], true];

        yield 'Redis over files' => [[self::STORE, 'default_application'], false];

        yield 'files over Redis' => [['default_application', self::STORE], false];
    }

    /**
     * @param list<string> $stores
     */
    #[Test]
    #[DataProvider('mappings')]
    #[DataProvider('withoutRedis')]
    public function aStoreThatAnswersIsNeverTakenForAnotherOne(array $stores, bool $isDefault): void
    {
        $this->map($stores, $isDefault);

        foreach (['', 'plugin'] as $namespace) {
            $adapter = $this->adapterWith(['one', 'two'], $namespace);
            self::assertTrue($adapter->deleteItem('one'));
            self::assertTrue($adapter->deleteItem('never_saved'));
            self::assertTrue($adapter->clear());
            self::assertFalse($adapter->hasItem('two'));
        }

        self::assertSame([], $this->log);
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function withoutRedis(): iterable
    {
        yield 'the area has no store of its own' => [[], false];

        yield 'the area is in the file store' => [['default_application'], false];
    }

    /**
     * As an upgrade of Moodle does, which purges every cache when it ends.
     */
    #[Test]
    public function storesThatMoodleTurnedOffAreNoFailure(): void
    {
        factory::disable_stores();
        $adapter = $this->adapterWith([]);

        self::assertTrue($adapter->deleteItem('one'));
        self::assertTrue($adapter->clear());
        self::assertSame([], $this->log);
    }

    /**
     * @param list<string> $stores
     */
    private function map(array $stores, bool $isDefault): void
    {
        $config = config_writer::instance();
        $config->set_definition_mappings('local_fixtureone/app', $stores);

        if ($isDefault) {
            foreach ($config->get_mode_mappings() as $mapping) {
                $this->modes[$mapping['mode']][] = $mapping['store'];
            }

            $config->set_mode_mappings([store::MODE_APPLICATION => [self::STORE]] + $this->modes);
        }

        cache_factory::reset();
    }

    /** Nothing answers at this address, as when the server is down. */
    private function serverStops(): void
    {
        $this->storeAt('127.0.0.1:1');
    }

    private function serverComesBack(): void
    {
        $this->storeAt((string) getenv('MIDDAG_REDIS'));
    }

    private function storeAt(string $address): void
    {
        config_writer::instance()->edit_store_instance(self::STORE, 'redis', ['server' => $address] + $this->store);
        cache_factory::reset();
    }

    /**
     * @param list<string> $keys
     */
    private function adapterWith(array $keys, string $namespace = ''): MoodleMucAdapter
    {
        $adapter = new MoodleMucAdapter('local_fixtureone', 'app', $namespace);
        $keep = function (string $message): void {
            $this->log[] = $message;
        };
        $adapter->setLogger(new class($keep) extends AbstractLogger {
            public function __construct(private readonly Closure $keep) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                ($this->keep)((string) $message);
            }
        });

        foreach ($keys as $key) {
            self::assertTrue($adapter->save($adapter->getItem($key)->set('old')));
        }

        return $adapter;
    }
}
