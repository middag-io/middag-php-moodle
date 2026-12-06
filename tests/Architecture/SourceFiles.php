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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the library's own source for the architecture tests.
 */
trait SourceFiles
{
    /**
     * @return array<string, string> relative path to content
     */
    private static function sources(): array
    {
        $root = \dirname(__DIR__, 2) . '/src';
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files['src/' . substr($file->getPathname(), \strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return array<string, string> relative path to class-like name declared in the file
     */
    private static function declaredClasses(): array
    {
        $classes = [];

        foreach (self::sources() as $path => $code) {
            $namespace = '';
            $tokens = PhpToken::tokenize($code);

            foreach ($tokens as $index => $token) {
                if ($token->is(T_NAMESPACE)) {
                    $namespace = trim($tokens[$index + 2]->text ?? '');
                }

                if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
                    $previous = $tokens[$index - 1] ?? null;

                    if ($previous instanceof PhpToken && $previous->is(T_DOUBLE_COLON)) {
                        continue;
                    }

                    $name = $tokens[$index + 2] ?? null;

                    if ($name instanceof PhpToken && $name->is(T_STRING)) {
                        $classes[$path] = $namespace . '\\' . $name->text;

                        break;
                    }
                }
            }
        }

        return $classes;
    }

    /**
     * Code of a file with comments removed.
     */
    private static function codeOnly(string $code): string
    {
        $out = '';

        foreach (PhpToken::tokenize($code) as $token) {
            if (!$token->is([T_COMMENT, T_DOC_COMMENT])) {
                $out .= $token->text;
            }
        }

        return $out;
    }
}
