<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Filesystem;

use Closure;
use Middag\Framework\Filesystem\Conformance\FilesystemConformanceTestCase;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Moodle\Filesystem\MoodledataFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The framework's filesystem kit over a temporary dataroot.
 *
 * @internal
 */
#[CoversClass(MoodledataFilesystem::class)]
final class MoodledataFilesystemConformanceTest extends FilesystemConformanceTestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/mdg-dataroot-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    protected function createFilesystem(): FilesystemInterface
    {
        return new MoodledataFilesystem(baseDir: $this->root);
    }

    protected function createFilesystemThatAcceptsTheRisks(): FilesystemInterface
    {
        return new MoodledataFilesystem(baseDir: $this->root, acceptNotWhole: true, acceptNotInOneStep: true);
    }

    protected function closeTheFolderOf(string $path): ?Closure
    {
        $folder = \dirname($this->root . '/' . $path);
        chmod($folder, 0o555);

        if (is_writable($folder)) {
            chmod($folder, 0o755);

            return null;
        }

        return static function () use ($folder): void {
            chmod($folder, 0o755);
        };
    }
}
