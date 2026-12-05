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

use Middag\Moodle\Definition\Contract\DefinitionInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * MDL-016 item 1: the ten definition classes exist, are `final readonly`,
 * carry `@api` and implement DefinitionInterface; src/Definition holds no
 * other class and imports nothing from the framework.
 *
 * @internal
 */
#[CoversNothing]
final class DefinitionSurfaceTest extends TestCase
{
    private const string DEFINITION_DIR = __DIR__ . '/../../src/Definition';

    #[Test]
    public function theTenDefinitionsAreFinalReadonlyApiAndImplementTheContract(): void
    {
        $classes = array_keys(DefinitionSamples::factories());
        self::assertCount(10, $classes);

        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);

            self::assertTrue($reflection->isFinal(), $class . ' must be final');
            self::assertTrue($reflection->isReadOnly(), $class . ' must be readonly');
            self::assertTrue($reflection->implementsInterface(DefinitionInterface::class), $class . ' must implement DefinitionInterface');
            self::assertMatchesRegularExpression('/^\s*\*\s*@api\b/m', (string) $reflection->getDocComment(), $class . ' must be tagged @api');
        }
    }

    #[Test]
    public function theContractIsApi(): void
    {
        $reflection = new ReflectionClass(DefinitionInterface::class);

        self::assertTrue($reflection->isInterface());
        self::assertMatchesRegularExpression('/^\s*\*\s*@api\b/m', (string) $reflection->getDocComment());
    }

    #[Test]
    public function srcDefinitionDeclaresExactlyTheTenClassesAndTheContract(): void
    {
        $declared = [];

        foreach (glob(self::DEFINITION_DIR . '/*.php') ?: [] as $file) {
            $declared[] = 'Middag\Moodle\Definition\\' . basename($file, '.php');
        }

        foreach (glob(self::DEFINITION_DIR . '/Contract/*.php') ?: [] as $file) {
            $declared[] = 'Middag\Moodle\Definition\Contract\\' . basename($file, '.php');
        }

        $expected = [...array_keys(DefinitionSamples::factories()), DefinitionInterface::class];
        sort($declared);
        sort($expected);

        self::assertSame($expected, $declared);
    }

    #[Test]
    public function srcDefinitionImportsNothingFromTheFramework(): void
    {
        $files = [
            ...(glob(self::DEFINITION_DIR . '/*.php') ?: []),
            ...(glob(self::DEFINITION_DIR . '/Contract/*.php') ?: []),
        ];
        self::assertNotSame([], $files);

        foreach ($files as $file) {
            self::assertStringNotContainsString(
                'Middag\Framework',
                (string) file_get_contents($file),
                basename($file) . ' must not reference Middag\Framework',
            );
        }
    }
}
