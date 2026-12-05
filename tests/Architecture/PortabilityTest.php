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
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Portability of src/ (MDL-L7 item 3).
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

    #[Test]
    public function srcDeclaresNoConcreteFacade(): void
    {
        $hits = [];

        foreach ($this->tokensBySourceFile() as $file => $tokens) {
            foreach ($tokens as $index => $token) {
                if (!$token->is(T_EXTENDS) || !$this->declaresAClass($tokens, $index)) {
                    continue;
                }

                $parent = $tokens[$index + 1]->text ?? '';
                $short = substr($parent, (int) strrpos('\\' . $parent, '\\'));

                if ($short === 'AbstractFacade' && !$this->isAbstract($tokens, $index)) {
                    $hits[] = sprintf('%s:%d extends %s', $file, $token->line, $parent);
                }
            }
        }

        self::assertSame([], $hits, "src/ declares a concrete facade; facades belong to the consumer plugin:\n" . implode("\n", $hits));
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function declaresAClass(array $tokens, int $extends): bool
    {
        // "class Name extends": an interface may extend too, and is not a facade.
        return ($tokens[$extends - 2] ?? null)?->is(T_CLASS) === true;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private function isAbstract(array $tokens, int $extends): bool
    {
        for ($i = $extends - 3; $i >= 0; --$i) {
            if ($tokens[$i]->is(T_ABSTRACT)) {
                return true;
            }

            if (!$tokens[$i]->is([T_FINAL, T_READONLY, T_ATTRIBUTE]) && $tokens[$i]->text !== ']') {
                return false;
            }
        }

        return false;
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
