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
 * MDL-016 item 3: the library writes no plugin file. The `db/*.php` files,
 * `version.php` and the language files of a plugin are written by its
 * developer (the definitions render arrays for them, nothing more); no class
 * under src/ writes into a plugin directory.
 *
 * Every call to a PHP filesystem write function under src/ must be listed in
 * ALLOWED_WRITERS with the place it writes to, and no listed call may name
 * `dirroot` (the code tree that holds the plugins) or `__DIR__` in its
 * arguments. A new writer fails until it is reviewed and listed here.
 *
 * @internal
 */
#[CoversNothing]
final class NoPluginFileWriterTest extends TestCase
{
    private const string SRC = __DIR__ . '/../../src';

    /** PHP functions that create, change or remove a file or a directory. */
    private const array WRITE_FUNCTIONS = [
        'chmod', 'chown', 'copy', 'file_put_contents', 'fopen', 'fputcsv', 'fputs', 'fwrite',
        'link', 'mkdir', 'move_uploaded_file', 'rename', 'rmdir', 'symlink', 'tempnam',
        'tmpfile', 'touch', 'unlink',
    ];

    /**
     * Reviewed writers: "<file relative to src>:<function>" => where it writes.
     */
    private const array ALLOWED_WRITERS = [
        'Mail/MoodleMailTransport.php:file_put_contents' => 'an attachment given as data, in a new directory of make_request_directory() ($CFG->localrequestdir), never a plugin directory',
        'Mail/MoodleMailTransport.php:unlink' => 'that attachment file, after the send',
        'Mail/MoodleMailTransport.php:rmdir' => 'the directory make_request_directory() made for that attachment, after the send',
        'Support/MessageSupport.php:file_put_contents' => 'a temporary attachment under make_temp_directory() (dataroot/temp), never a plugin directory',
        'Filesystem/MoodledataFilesystem.php:mkdir' => 'its own root under $CFG->dataroot, never a plugin directory',
        'Runtime/MoodleContainerCache.php:mkdir' => 'the container dump directory under $CFG->localcachedir, never a plugin directory',
        'Runtime/MoodleContainerCache.php:chmod' => 'the container dump file under $CFG->localcachedir, never a plugin directory',
    ];

    /** Names that point at the code tree of the site, where plugins live. */
    private const array PLUGIN_TREE_MARKERS = ['dirroot', '__DIR__', '__FILE__'];

    #[Test]
    public function everyFilesystemWriteUnderSrcIsAReviewedNonPluginWriter(): void
    {
        $calls = $this->writeCalls();
        $unlisted = [];

        foreach ($calls as $call) {
            if (!isset(self::ALLOWED_WRITERS[$call['key']])) {
                $unlisted[] = sprintf('%s:%d calls %s()', $call['file'], $call['line'], $call['function']);
            }
        }

        self::assertSame([], $unlisted, "Unreviewed filesystem writes under src/ (the library writes no plugin file, MDL-016 item 3):\n" . implode("\n", $unlisted));
    }

    #[Test]
    public function noWriteCallNamesThePluginCodeTree(): void
    {
        $violations = [];

        foreach ($this->writeCalls() as $call) {
            foreach (self::PLUGIN_TREE_MARKERS as $marker) {
                if (str_contains($call['arguments'], $marker)) {
                    $violations[] = sprintf('%s:%d %s() names %s', $call['file'], $call['line'], $call['function'], $marker);
                }
            }
        }

        self::assertSame([], $violations, implode("\n", $violations));
    }

    #[Test]
    public function everyListedWriterStillExists(): void
    {
        $found = array_unique(array_column($this->writeCalls(), 'key'));
        $stale = array_values(array_diff(array_keys(self::ALLOWED_WRITERS), $found));

        self::assertSame([], $stale, 'Remove the stale entries from ALLOWED_WRITERS: ' . implode(', ', $stale));
    }

    /**
     * Function calls of WRITE_FUNCTIONS under src/, with their argument text.
     *
     * @return list<array{file: string, line: int, function: string, key: string, arguments: string}>
     */
    private function writeCalls(): array
    {
        $calls = [];
        $root = (string) realpath(self::SRC);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            $tokens = array_values(array_filter(
                PhpToken::tokenize((string) file_get_contents($file->getPathname())),
                static fn (PhpToken $token): bool => !$token->isIgnorable(),
            ));

            foreach ($tokens as $index => $token) {
                $name = strtolower(ltrim($token->text, '\\'));

                if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || !in_array($name, self::WRITE_FUNCTIONS, true)) {
                    continue;
                }

                if (($tokens[$index + 1]->text ?? '') !== '(') {
                    continue;
                }

                $previous = $tokens[$index - 1] ?? null;

                // A method or a declaration of the same name is not the PHP function.
                if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])) {
                    continue;
                }

                $calls[] = [
                    'file' => $relative,
                    'line' => $token->line,
                    'function' => $name,
                    'key' => $relative . ':' . $name,
                    'arguments' => $this->argumentText($tokens, $index + 1),
                ];
            }
        }

        return $calls;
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
            $text .= $tokens[$i]->text . ' ';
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
