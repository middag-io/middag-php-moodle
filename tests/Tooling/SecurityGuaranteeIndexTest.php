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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every row of the "Security guarantees" table of API-STABILITY.md names at
 * least one test, as `tests/<path>.php::<method>`, and each named test exists
 * and is a PHPUnit test (its own or inherited from a framework conformance
 * kit): renaming or removing a test that proves a guarantee fails here.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityGuaranteeIndexTest extends TestCase
{
    #[Test]
    public function everyGuaranteeNamesTestsThatExist(): void
    {
        $rows = $this->rows();

        self::assertGreaterThanOrEqual(10, count($rows), 'the "Security guarantees" table lost rows: the parse is broken');

        $problems = [];

        foreach ($rows as $guarantee => $tests) {
            if ([] === $tests) {
                $problems[] = $guarantee . ': names no test';
            }

            foreach ($tests as [$path, $method]) {
                $problem = $this->problemOf($path, $method);

                if (null !== $problem) {
                    $problems[] = $guarantee . ': ' . $path . '::' . $method . ' ' . $problem;
                }
            }
        }

        self::assertSame([], $problems);
    }

    /**
     * @return array<string, list<array{string, string}>> guarantee to its tests
     */
    private function rows(): array
    {
        $document = (string) file_get_contents(dirname(__DIR__, 2) . '/API-STABILITY.md');
        $start = strpos($document, "\n## Security guarantees\n");
        self::assertNotFalse($start, 'API-STABILITY.md has no "## Security guarantees" section');

        $end = strpos($document, "\n## ", $start + 1);
        $section = substr($document, $start, false === $end ? null : $end - $start);

        $rows = [];

        foreach (explode("\n", $section) as $line) {
            if (!str_starts_with($line, '|')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, " |\t")));

            if (count($cells) < 3 || 'Guarantee' === $cells[0] || 1 === preg_match('/^-+$/', $cells[0])) {
                continue;
            }

            preg_match_all('/`(tests\/[^`:]+\.php)::(\w+)`/', (string) end($cells), $found, PREG_SET_ORDER);
            $rows[$cells[0]] = array_map(static fn (array $match): array => [$match[1], $match[2]], $found);
        }

        return $rows;
    }

    private function problemOf(string $path, string $method): ?string
    {
        if (!is_file(dirname(__DIR__, 2) . '/' . $path)) {
            return 'names a file that does not exist';
        }

        $class = 'Middag\Moodle\Tests\\' . str_replace('/', '\\', substr($path, strlen('tests/'), -strlen('.php')));

        if (!class_exists($class)) {
            return 'names a class that does not load';
        }

        if (!method_exists($class, $method)) {
            return 'names a method the class does not have';
        }

        $reflection = new ReflectionMethod($class, $method);

        if ([] === $reflection->getAttributes(Test::class) && !str_starts_with($method, 'test')) {
            return 'names a method that is not a test';
        }

        return null;
    }
}
