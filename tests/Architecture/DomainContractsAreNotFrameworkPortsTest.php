<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * MDL-002: the interfaces of the host domain (`Domain/<Subsystem>/Contract/`)
 * are local surface of this adapter, never framework ports. Each one is an
 * interface of this package that extends no framework type, and the framework
 * never names a type of this package.
 *
 * @internal
 */
#[CoversNothing]
final class DomainContractsAreNotFrameworkPortsTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noDomainContractExtendsAFrameworkType(): void
    {
        $contracts = [];
        $problems = [];

        foreach (self::declaredClasses() as $path => $class) {
            if (1 !== preg_match('#^src/Domain/[^/]+/Contract/[^/]+\.php$#', $path)) {
                continue;
            }

            $contracts[] = $class;
            $reflection = new ReflectionClass($class);

            if (!$reflection->isInterface()) {
                $problems[] = $class . ' is not an interface';
            }

            foreach ($reflection->getInterfaceNames() as $parent) {
                if (!str_starts_with($parent, 'Middag\Moodle\\')) {
                    $problems[] = $class . ' extends ' . $parent;
                }
            }
        }

        self::assertGreaterThanOrEqual(10, count($contracts), 'no domain contract found: the scan is broken');
        self::assertSame([], $problems);
    }

    #[Test]
    public function theFrameworkNamesNoTypeOfThisPackage(): void
    {
        $root = \dirname(__DIR__, 2) . '/vendor/middag-io/framework/src';
        self::assertDirectoryExists($root);

        $hits = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && 'php' === $file->getExtension() && str_contains((string) file_get_contents($file->getPathname()), 'Middag\Moodle\\')) {
                $hits[] = substr($file->getPathname(), \strlen($root) + 1);
            }
        }

        self::assertSame([], $hits);
    }
}
