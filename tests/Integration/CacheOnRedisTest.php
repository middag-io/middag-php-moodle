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
use core_cache\config_writer;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use Middag\Moodle\Tests\Integration\Fixture\ReadsTheCacheInAnotherProcess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Redis;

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

    protected function setUp(): void
    {
        parent::setUp();
        $address = (string) getenv('MIDDAG_REDIS');
        self::assertMatchesRegularExpression('/^[^:]+:\d+$/', $address, 'MIDDAG_REDIS names a Redis server of the tests only, as host:port.');
        [$host, $port] = explode(':', $address);
        $this->server = new Redis();
        $this->server->connect($host, (int) $port);

        $config = config_writer::instance();
        $config->add_store_instance(self::STORE, 'redis', ['server' => $address, 'prefix' => 'it_' . bin2hex(random_bytes(4)) . '_', 'serializer' => Redis::SERIALIZER_PHP]);
        $config->set_definition_mappings('local_fixtureone/app', [self::STORE]);
        cache_factory::reset();
    }

    protected function tearDown(): void
    {
        $this->server->rawCommand('REPLICAOF', 'NO', 'ONE');
        cache::make('local_fixtureone', 'app')->purge();
        $config = config_writer::instance();
        $config->set_definition_mappings('local_fixtureone/app', []);
        $config->delete_store_instance(self::STORE);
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
        self::assertSame([], $this->server->keys('it_*'), 'nothing of the check is left');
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
     * @param list<string> $keys
     */
    private function adapterWith(array $keys): MoodleMucAdapter
    {
        $adapter = new MoodleMucAdapter('local_fixtureone', 'app');
        $adapter->setLogger(new NullLogger());

        foreach ($keys as $key) {
            self::assertTrue($adapter->save($adapter->getItem($key)->set('old')));
        }

        return $adapter;
    }
}
