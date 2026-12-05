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
 * No library code reads or writes the framework's process-wide HostContext:
 * each product's component context reaches its code through its container.
 *
 * @internal
 */
#[CoversNothing]
final class NoHostContextAccessTest extends TestCase
{
    use SourceFiles;

    #[Test]
    public function noSourceTouchesHostContext(): void
    {
        $hits = [];

        foreach (self::sources() as $path => $code) {
            if (preg_match('/Middag\\\Framework\\\Kernel\\\HostContext\b|\bHostContext::/', self::codeOnly($code)) === 1) {
                $hits[] = $path;
            }
        }

        self::assertSame([], $hits);
    }
}
