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
use Middag\Framework\Kernel\Facade\AbstractFacade as FrameworkFacade;
use Middag\Moodle\Runtime\Facade\AbstractFacade;
use Middag\Moodle\Tests\ClassLoadabilityTest;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Portability of src/.
 *
 * - No lateral coupling: the only MIDDAG namespaces src/ may name are its
 *   own, the framework's and the ui's. Another host adapter, or any other
 *   package of the vendor, is out. The runtime allowlist of the CI purity job
 *   enforces the same rule on composer.json and on every import; this test
 *   keeps it in the unit suite too.
 * - No concrete facade in src/: the library ships the facade base only. A
 *   facade binds a product's container slot, so it belongs to the consumer
 *   plugin, never to the adapter.
 *
 * @internal
 */
#[CoversNothing]
final class PortabilityTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../src';

    /** The MIDDAG namespaces src/ may name. */
    private const array ALLOWED_MIDDAG_NAMESPACES = ['Middag\Moodle', 'Middag\Framework', 'Middag\Ui'];

    #[Test]
    public function srcNamesNoOtherMiddagPackage(): void
    {
        $hits = [];

        foreach ($this->tokensBySourceFile() as $file => $tokens) {
            foreach ($tokens as $token) {
                if (!$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    continue;
                }

                $name = ltrim($token->text, '\\');

                if (stripos($name, 'Middag\\') !== 0) {
                    continue;
                }

                $allowed = array_filter(
                    self::ALLOWED_MIDDAG_NAMESPACES,
                    static fn (string $prefix): bool => $name === $prefix || str_starts_with($name, $prefix . '\\'),
                );

                if ($allowed === []) {
                    $hits[] = sprintf('%s:%d %s', $file, $token->line, $name);
                }
            }
        }

        self::assertSame([], $hits, "src/ names a MIDDAG package outside its allowlist:\n" . implode("\n", $hits));
    }

    /**
     * Reflection over every class under src/ that loads without a booted
     * host (the classmap of ClassLoadabilityTest), so a facade that extends
     * the base indirectly, or through an aliased import, is found too.
     */
    #[Test]
    public function srcDeclaresNoConcreteFacade(): void
    {
        $hits = [];

        foreach (ClassLoadabilityTest::classProvider() as [$class]) {
            if (!class_exists($class)) {
                continue;
            }

            if ((new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            if (is_subclass_of($class, AbstractFacade::class) || is_subclass_of($class, FrameworkFacade::class)) {
                $hits[] = $class;
            }
        }

        self::assertSame([], $hits, "src/ declares a concrete facade; facades belong to the consumer plugin:\n" . implode("\n", $hits));
    }

    /**
     * @return array<string, list<PhpToken>>
     */
    private function tokensBySourceFile(): array
    {
        $root = (string) realpath(self::SRC);
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $files[substr($file->getPathname(), strlen($root) + 1)] = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($file->getPathname())),
                static fn (PhpToken $token): bool => !$token->isIgnorable(),
            ));
        }

        return $files;
    }
}
