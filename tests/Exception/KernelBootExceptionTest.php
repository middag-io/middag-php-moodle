<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Exception;

use Middag\Moodle\Exception\KernelBootException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Moodle prints the text of an exception in the page.
 *
 * @internal
 */
#[CoversClass(KernelBootException::class)]
final class KernelBootExceptionTest extends TestCase
{
    #[Test]
    public function onlyACommandReadsTheCauseInTheText(): void
    {
        $text = static fn (string $sapi): string => (string) (new ReflectionMethod(KernelBootException::class, 'text'))
            ->invoke(null, 'local_example\kernel', new RuntimeException('secret of the cause'), $sapi);

        self::assertStringContainsString('secret of the cause', $text('cli'));
        self::assertSame('The kernel of local_example\kernel failed to boot (RuntimeException).', $text('fpm-fcgi'));
        self::assertStringNotContainsString('secret', $text('apache2handler'));
    }
}
