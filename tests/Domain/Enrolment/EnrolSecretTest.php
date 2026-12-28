<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Domain\Enrolment;

use Middag\Moodle\Domain\Enrolment\Enrol;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** @internal */
#[CoversClass(Enrol::class)]
final class EnrolSecretTest extends TestCase
{
    #[Test]
    public function theEnrolmentKeyNeverLeavesInTheArrayOrTheJson(): void
    {
        $enrol = Enrol::fromRecord((object) ['id' => 2, 'enrol' => 'self', 'password' => 'course-key']);

        self::assertArrayNotHasKey('password', $enrol->toArray());
        self::assertStringNotContainsString('course-key', (string) json_encode($enrol));
        self::assertSame('course-key', $enrol->toRecord()->password);
    }
}
