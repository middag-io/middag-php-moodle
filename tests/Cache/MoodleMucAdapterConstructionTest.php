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

use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Exception\MoodleConfigurationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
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
    #[Test]
    public function itIsAnAbstractAdapterTakingComponentAndArea(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'items', areaFactory: (new FakeMucArea())->factory());

        self::assertInstanceOf(AbstractAdapter::class, $adapter);
        self::assertTrue((new ReflectionClass($adapter))->isFinal());
    }

    #[Test]
    #[DataProvider('emptyArguments')]
    public function itThrowsWithoutComponentOrArea(string $component, string $area): void
    {
        $this->expectException(MoodleConfigurationException::class);

        new MoodleMucAdapter($component, $area, areaFactory: (new FakeMucArea())->factory());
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
        $adapter = new MoodleMucAdapter('local_example', 'missing', areaFactory: static function (): never {
            throw new RuntimeException('Invalid cache definition');
        });

        $this->expectException(MoodleConfigurationException::class);
        $this->expectExceptionMessage('local_example/missing');

        $adapter->hasItem('k');
    }

    #[Test]
    public function itNeverFallsBackToMemoryWhenTheAreaCannotBeBuilt(): void
    {
        $adapter = new MoodleMucAdapter('local_example', 'missing', areaFactory: static fn (): null => null);

        $this->expectException(MoodleConfigurationException::class);

        $adapter->getItem('k');
    }
}
