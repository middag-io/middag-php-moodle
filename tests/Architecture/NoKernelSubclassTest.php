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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The adapter ships no subclass of Symfony's `HttpKernel` (the kernel is the
 * framework's `http_kernel` service) and no class named `HttpKernel` or
 * `HttpKernelInterface`.
 *
 * @internal
 */
#[CoversNothing]
final class NoKernelSubclassTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noClassExtendsAnHttpKernel(): void
    {
        $offenders = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bextends\s+\\\?(?:[\w\\\]+\\\)?HttpKernel\b/', self::codeOnly($code)) === 1) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders);
    }

    #[Test]
    public function noClassIsNamedHttpKernelOrHttpKernelInterface(): void
    {
        $offenders = [];

        foreach (self::declaredClasses() as $path => $class) {
            $short = substr($class, (int) strrpos($class, '\\') + 1);

            if (\in_array($short, ['HttpKernel', 'HttpKernelInterface'], true)) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders);
    }

    #[Test]
    public function noClassImplementsTheHttpKernelInterface(): void
    {
        $offenders = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/\bimplements\b[^{]*\bHttpKernelInterface\b/', self::codeOnly($code)) === 1) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders);
    }
}
