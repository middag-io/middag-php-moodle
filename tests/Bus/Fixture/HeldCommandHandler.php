<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use RuntimeException;

/**
 * @internal
 */
final class HeldCommandHandler
{
    public static int $calls = 0;

    public static bool $fails = false;

    public function __invoke(HeldCommand $command): void
    {
        ++self::$calls;

        if (self::$fails) {
            throw new RuntimeException('not yet');
        }
    }
}
