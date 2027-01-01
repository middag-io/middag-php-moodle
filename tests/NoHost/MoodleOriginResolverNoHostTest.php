<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\NoHost;

use Middag\Moodle\Logging\MoodleOriginResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(MoodleOriginResolver::class)]
final class MoodleOriginResolverNoHostTest extends TestCase
{
    public function testResolvesToTheWayInOfThePhpProcessWithNoMoodle(): void
    {
        // CLI_SCRIPT is not defined by this bootstrap, so the framework answers.
        self::assertSame('cli', (new MoodleOriginResolver())->resolve());
    }
}
