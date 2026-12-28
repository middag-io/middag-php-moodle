<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Conformance;

use Closure;
use Middag\Framework\Cache\Conformance\CacheAdapterConformanceTestCase;
use Middag\Moodle\Cache\MoodleMucAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Cache\Adapter\AdapterInterface;

/**
 * The MUC adapter passes the framework's cache conformance kit, including the
 * clause for a missing area.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleCacheAdapterTest extends CacheAdapterConformanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_cache_store'] = [];
        $GLOBALS['__middag_test_cache_simple_keys'] = true;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws'], $GLOBALS['__middag_test_cache_down']);

        parent::tearDown();
    }

    protected function createAdapter(): AdapterInterface
    {
        return new MoodleMucAdapter('local_example', 'items');
    }

    protected function breakBackend(): Closure
    {
        $GLOBALS['__middag_test_cache_down'] = true;

        return static function (): void {
            unset($GLOBALS['__middag_test_cache_down']);
        };
    }

    protected function createMisconfigured(): Closure
    {
        return static fn (): MoodleMucAdapter => new MoodleMucAdapter('', '');
    }
}
