<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security;

use Middag\Moodle\Http\Security\LoginAsScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A "login as" bound to a course stays inside that course; any other "login
 * as" is not bound by the rule.
 *
 * @internal
 */
#[CoversClass(LoginAsScope::class)]
final class LoginAsScopeTest extends TestCase
{
    #[Test]
    #[DataProvider('decisions')]
    public function theDecision(?object $loginAs, object $route, bool $refused): void
    {
        self::assertSame($refused, LoginAsScope::refuses($loginAs, $route));
    }

    /**
     * @return iterable<string, array{?object, object, bool}>
     */
    public static function decisions(): iterable
    {
        $system = (object) ['id' => 1, 'contextlevel' => 10, 'path' => '/1'];
        $category = (object) ['id' => 3, 'contextlevel' => 40, 'path' => '/1/3'];
        $course = (object) ['id' => 20, 'contextlevel' => 50, 'instanceid' => 4, 'path' => '/1/3/20'];
        $module = (object) ['id' => 21, 'contextlevel' => 70, 'path' => '/1/3/20/21'];
        $sibling = (object) ['id' => 200, 'contextlevel' => 50, 'instanceid' => 40, 'path' => '/1/3/200'];

        yield 'course-bound on the system context' => [$course, $system, true];

        yield 'course-bound on the parent category' => [$course, $category, true];

        yield 'course-bound on another course whose path shares the prefix' => [$course, $sibling, true];

        yield 'course-bound on a route context without a path' => [$course, (object) ['id' => 1], true];

        yield 'course-bound on its own course' => [$course, $course, false];

        yield 'course-bound on a module of its course' => [$course, $module, false];

        yield 'course level without a path refuses' => [(object) ['contextlevel' => 50], $course, true];

        yield 'site-level on the system context' => [$system, $system, false];

        yield 'site-level on a course' => [$system, $course, false];

        yield 'category-level on the system context' => [$category, $system, true];

        yield 'category-level on a course of its category' => [$category, $course, false];

        yield 'module-level on the system context' => [$module, $system, true];

        yield 'module-level on its own module' => [$module, $module, false];

        yield 'user-level on the system context' => [(object) ['id' => 30, 'contextlevel' => 30, 'path' => '/1/30'], $system, true];

        yield 'level missing refuses' => [(object) ['path' => '/1/3'], $system, true];

        yield 'no login-as context' => [null, $system, false];
    }
}
