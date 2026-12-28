<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cache;

use coding_exception;
use Middag\Framework\Cache\Internal\FailurePause;
use Middag\Framework\Cache\Internal\GuardedPool;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Cache\Adapter\AbstractAdapter;

/**
 * The adapter is an AbstractAdapter, takes component and area, throws without
 * them and for a missing area, and never falls back to memory.
 *
 * @internal
 */
#[CoversClass(MoodleMucAdapter::class)]
final class MoodleMucAdapterConstructionTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['__middag_test_cache_store'] = [];
        $GLOBALS['__middag_test_cache_simple_keys'] = true;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cache_store'], $GLOBALS['__middag_test_cache_simple_keys'], $GLOBALS['__middag_test_cache_make_throws'], $GLOBALS['__middag_test_cache_declared']);
    }

    #[Test]
    public function itIsAnAbstractAdapterTakingComponentAndArea(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items');

        self::assertInstanceOf(AbstractAdapter::class, $adapter);
        self::assertTrue((new ReflectionClass($adapter))->isFinal());
    }

    #[Test]
    #[DataProvider('emptyArguments')]
    public function itThrowsWithoutComponentOrArea(string $component, string $area): void
    {
        $this->expectException(MoodleConfigurationException::class);

        new MoodleMucAdapter($component, $area);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function emptyArguments(): iterable
    {
        yield 'empty component' => ['', 'items'];

        yield 'empty area' => ['local_example', ''];
    }

    #[Test]
    public function itThrowsForAMissingAreaOnFirstUseNotOnConstruction(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = new coding_exception('The requested cache definition does not exist.');
        $adapter = new MoodleMucAdapter('local_example', 'missing');

        $this->expectException(MoodleConfigurationException::class);
        $this->expectExceptionMessage('local_example/missing');

        $adapter->hasItem('k');
    }

    #[Test]
    public function aCacheThatMoodleCannotOpenIsEmptyAndRestsAsAnyOtherThatFails(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = true;
        $GLOBALS['__middag_test_cache_declared'] = true;
        RecordingLogger::$records = [];
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->setLogger(new RecordingLogger());

        self::assertFalse($adapter->hasItem('k'));
        self::assertFalse($adapter->getItem('k')->isHit());
        self::assertFalse($adapter->save($adapter->getItem('k')->set('v')));
        self::assertFalse($adapter->deleteItem('k'));
        self::assertSame('done', $adapter->get('k', static fn (): string => 'done'));
        self::assertNotSame([], RecordingLogger::$records);

        $pause = new FailurePause();
        GuardedPool::over(new MoodleMucAdapter('local_example', 'items'), $pause)->hasItem('k');
        self::assertTrue($pause->isPaused());

        unset($GLOBALS['__middag_test_cache_make_throws']);
        self::assertTrue($adapter->save($adapter->getItem('k')->set('v')), 'it opens again when Moodle can');
        self::assertSame('v', $adapter->getItem('k')->get());
    }

    #[Test]
    public function aStoreThatFailsAsMoodleSaysAMissingAreaIsStillAFailure(): void
    {
        $GLOBALS['__middag_test_cache_make_throws'] = new coding_exception('File store path does not exist and can not be created.');
        $GLOBALS['__middag_test_cache_declared'] = true;
        $adapter = new MoodleMucAdapter('local_example', 'items');
        $adapter->setLogger(new RecordingLogger());

        self::assertFalse($adapter->hasItem('k'));
    }
}
