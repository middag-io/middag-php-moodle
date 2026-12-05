<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Definition;

use Closure;
use Middag\Moodle\Definition\Contract\DefinitionInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MDL-016 item 5: `isCompatible()` honours `minMoodle` and `maxMoodle` on
 * each of the ten definitions. Both bounds are inclusive, compared with
 * version_compare(); a null bound is open.
 *
 * @internal
 */
#[CoversNothing]
final class DefinitionVersionRangeTest extends TestCase
{
    /**
     * @param Closure(?string, ?string): DefinitionInterface $factory
     */
    #[Test]
    #[DataProvider('definitions')]
    public function bothBoundsAreInclusive(string $class, Closure $factory): void
    {
        $definition = $factory('4.5', '5.1');

        self::assertFalse($definition->isCompatible('4.4'), $class . ': below minMoodle');
        self::assertTrue($definition->isCompatible('4.5'), $class . ': at minMoodle');
        self::assertTrue($definition->isCompatible('5.0'), $class . ': inside the range');
        self::assertTrue($definition->isCompatible('5.1'), $class . ': at maxMoodle');
        self::assertFalse($definition->isCompatible('5.2'), $class . ': above maxMoodle');
    }

    /**
     * @param Closure(?string, ?string): DefinitionInterface $factory
     */
    #[Test]
    #[DataProvider('definitions')]
    public function aNullBoundIsOpen(string $class, Closure $factory): void
    {
        $open = $factory(null, null);
        self::assertTrue($open->isCompatible('3.9'), $class . ': no bounds, old version');
        self::assertTrue($open->isCompatible('9.0'), $class . ': no bounds, future version');

        $minOnly = $factory('4.5', null);
        self::assertFalse($minOnly->isCompatible('4.4'), $class . ': min only, below');
        self::assertTrue($minOnly->isCompatible('9.0'), $class . ': min only, no ceiling');

        $maxOnly = $factory(null, '5.1');
        self::assertTrue($maxOnly->isCompatible('3.9'), $class . ': max only, no floor');
        self::assertFalse($maxOnly->isCompatible('5.2'), $class . ': max only, above');
    }

    /**
     * @return array<string, array{class-string<DefinitionInterface>, Closure(?string, ?string): DefinitionInterface}>
     */
    public static function definitions(): array
    {
        return DefinitionSamples::provider();
    }
}
