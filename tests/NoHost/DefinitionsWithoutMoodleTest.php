<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\NoHost;

use Closure;
use Middag\Moodle\Definition\Contract\DefinitionInterface;
use Middag\Moodle\Tests\Definition\DefinitionSamples;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MDL-016 item 6: the definitions run without a Moodle bootstrap. This suite
 * (phpunit.no-host.xml) defines no Moodle constant, function or class, so a
 * definition that reached into the host would fail here. A `db/*.php` file
 * builds its arrays from these classes before Moodle has loaded anything of
 * the plugin.
 *
 * @internal
 */
#[CoversNothing]
final class DefinitionsWithoutMoodleTest extends TestCase
{
    #[Test]
    public function noMoodleRuntimeIsLoaded(): void
    {
        self::assertFalse(defined('MOODLE_INTERNAL'));
        self::assertFalse(class_exists('moodle_url', false));
        self::assertFalse(function_exists('get_string'));
    }

    /**
     * @param Closure(?string, ?string): DefinitionInterface $factory
     */
    #[Test]
    #[DataProvider('definitions')]
    public function eachDefinitionRendersWithoutTheHost(string $class, Closure $factory): void
    {
        $definition = $factory('4.5', null);

        self::assertInstanceOf($class, $definition);
        self::assertNotSame('', $definition->getName());
        self::assertNotSame([], $definition->toMoodleArray('local_example'));
        self::assertTrue($definition->isCompatible('5.0'));
        self::assertFalse(defined('MOODLE_INTERNAL'), $class . ' must not bootstrap Moodle');
    }

    /**
     * @return array<string, array{class-string<DefinitionInterface>, Closure(?string, ?string): DefinitionInterface}>
     */
    public static function definitions(): array
    {
        return DefinitionSamples::provider();
    }
}
