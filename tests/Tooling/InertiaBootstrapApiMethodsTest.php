<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Tooling;

use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;

/**
 * `MoodleInertiaBootstrap` is internal, but plugins call two of its methods:
 * exactly `configuration()` and `htmlBootstrap()` carry `@api`, and
 * API-STABILITY.md states both signatures with their parameter names.
 *
 * @internal
 */
#[CoversNothing]
final class InertiaBootstrapApiMethodsTest extends TestCase
{
    private const array API_METHODS = ['configuration', 'htmlBootstrap'];

    #[Test]
    public function theClassStaysInternal(): void
    {
        $docblock = (string) (new ReflectionClass(MoodleInertiaBootstrap::class))->getDocComment();

        self::assertMatchesRegularExpression('/@internal\b/', $docblock);
        self::assertDoesNotMatchRegularExpression('/@api\b/', $docblock);
    }

    #[Test]
    public function exactlyTheTwoMethodsCarryTheApiTag(): void
    {
        $tagged = [];

        foreach ((new ReflectionClass(MoodleInertiaBootstrap::class))->getMethods() as $method) {
            if (1 === preg_match('/@api\b/', (string) $method->getDocComment())) {
                $tagged[] = $method->getName();
            }
        }

        sort($tagged);

        self::assertSame(self::API_METHODS, $tagged);
    }

    #[Test]
    public function theStabilityDocumentStatesBothSignatures(): void
    {
        $document = (string) file_get_contents(dirname(__DIR__, 2) . '/API-STABILITY.md');

        foreach (self::API_METHODS as $name) {
            $method = new ReflectionMethod(MoodleInertiaBootstrap::class, $name);
            $parameters = array_map(
                static fn (ReflectionParameter $parameter): string => $parameter->getType() . ' $' . $parameter->getName(),
                $method->getParameters(),
            );
            $return = (new ReflectionClass((string) $method->getReturnType()))->getShortName();
            $parameters = array_map(static fn (string $parameter): string => (string) preg_replace('/^[A-Za-z\\\]+\\\/', '', $parameter), $parameters);
            $signature = sprintf('MoodleInertiaBootstrap::%s(%s): %s', $name, implode(', ', $parameters), $return);

            self::assertStringContainsString($signature, $document, $name . ' is not stated with its signature');
        }
    }
}
