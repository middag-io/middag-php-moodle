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
 * MDL-028 item 39: nothing under src/ uses DBAL or reflects into the DML
 * driver. Every query goes through the public API of the global `$DB`
 * (`moodle_database`); the adapter never names a concrete driver class and
 * never opens the private state of the connection to reach the PDO or the
 * native link.
 *
 * @internal
 */
#[CoversNothing]
final class NoDbalNoDriverReflectionTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../src';

    /** Calls that open the private state of an object. */
    private const array REFLECTIVE_CALLS = [
        'reflectionclass', 'reflectionobject', 'reflectionproperty', 'reflectionmethod',
        'bind', 'bindto', 'call', 'setaccessible', 'get_object_vars', 'get_mangled_object_vars',
    ];

    /** Argument text that points at the DML connection. */
    private const string CONNECTION_PATTERN = '/\$DB\b|\$db\b|->db\b|moodle_database|_native_|dml/i';

    #[Test]
    public function srcUsesNoDbal(): void
    {
        $hits = [];

        foreach ($this->tokensBySourceFile() as $file => $tokens) {
            foreach ($tokens as $token) {
                if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) && preg_match('/^\\\?Doctrine\\\DBAL\b/i', $token->text) === 1) {
                    $hits[] = sprintf('%s:%d %s', $file, $token->line, $token->text);
                }
            }
        }

        self::assertSame([], $hits, "src/ uses DBAL (MDL-028 item 39):\n" . implode("\n", $hits));
    }

    #[Test]
    public function srcNamesNoConcreteDmlDriver(): void
    {
        $hits = [];

        foreach ($this->tokensBySourceFile() as $file => $tokens) {
            foreach ($tokens as $token) {
                if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CONSTANT_ENCAPSED_STRING])
                    && preg_match('/[a-z]+_native_moodle_database|\bmoodle_read_slave_trait\b/i', $token->text) === 1) {
                    $hits[] = sprintf('%s:%d %s', $file, $token->line, $token->text);
                }
            }
        }

        self::assertSame([], $hits, "src/ names a concrete DML driver (MDL-028 item 39):\n" . implode("\n", $hits));
    }

    #[Test]
    public function srcNeverReflectsIntoTheConnection(): void
    {
        $hits = [];

        foreach ($this->tokensBySourceFile() as $file => $tokens) {
            foreach ($tokens as $index => $token) {
                $name = strtolower(ltrim($token->text, '\\'));

                if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || !in_array($name, self::REFLECTIVE_CALLS, true)) {
                    continue;
                }

                if (($tokens[$index + 1]->text ?? '') !== '(') {
                    continue;
                }

                $arguments = $this->argumentText($tokens, $index + 1);

                if (preg_match(self::CONNECTION_PATTERN, $arguments) === 1) {
                    $hits[] = sprintf('%s:%d %s%s', $file, $token->line, $token->text, $arguments);
                }
            }
        }

        self::assertSame([], $hits, "src/ reflects into the DML connection (MDL-028 item 39):\n" . implode("\n", $hits));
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

    /**
     * Text of the balanced parenthesised argument list that starts at $open.
     *
     * @param list<PhpToken> $tokens
     */
    private function argumentText(array $tokens, int $open): string
    {
        $depth = 0;
        $text = '';
        $count = count($tokens);

        for ($i = $open; $i < $count; ++$i) {
            $text .= $tokens[$i]->text;
            $depth += match ($tokens[$i]->text) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if ($depth === 0) {
                break;
            }
        }

        return $text;
    }
}
