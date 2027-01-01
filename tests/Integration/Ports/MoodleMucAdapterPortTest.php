<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use cache;
use Closure;
use Middag\Framework\Cache\Conformance\CacheAdapterConformanceTestCase;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Tests\Integration\Fixture\HoldsTheFilesOfACache;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\Cache\Adapter\AdapterInterface;

/**
 * The framework's cache kit against Moodle's real MUC, in the area a fixture
 * plugin declares.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleMucAdapterPortTest extends CacheAdapterConformanceTestCase
{
    use HoldsTheFilesOfACache;

    /** @var list<MoodleMucAdapter> */
    private array $adapters = [];

    protected function tearDown(): void
    {
        $this->letTheFilesGo();
        cache::make('local_fixtureone', 'app')->purge();
        parent::tearDown();
    }

    protected function createAdapter(): AdapterInterface
    {
        return $this->adapters[] = new MoodleMucAdapter('local_fixtureone', 'app');
    }

    /**
     * The area of each adapter is swapped for one that throws, as a store that
     * is down does, and put back after.
     */
    protected function breakBackend(): Closure
    {
        $area = new ReflectionProperty(MoodleMucAdapter::class, 'area');
        $down = new class {
            public function __call(string $name, array $arguments): never
            {
                throw new RuntimeException('the cache is down');
            }
        };
        $kept = [];

        foreach ($this->adapters as $adapter) {
            $kept[] = [$adapter, $area->getValue($adapter)];
            $area->setValue($adapter, $down);
        }

        return static function () use ($area, $kept): void {
            foreach ($kept as [$adapter, $real]) {
                $area->setValue($adapter, $real);
            }
        };
    }

    /**
     * The file store of Moodle keeps the file of this entry.
     */
    protected function refuseToClear(string $key): Closure
    {
        $this->holdTheFileOf($this->adapters[array_key_last($this->adapters)], $key);

        return $this->letTheFilesGo(...);
    }

    protected function createMisconfigured(): Closure
    {
        return static fn (): MoodleMucAdapter => new MoodleMucAdapter('', '');
    }
}
