<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Controller;

use core\context;
use core\context\course;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The scope each `#[Auth]` declaration brings: an ancestor's requirement keeps
 * its own (system) scope under a child that declares a course scope.
 *
 * @internal
 */
#[CoversClass(MoodleCapabilityChecker::class)]
final class RequirementScopeTest extends SecurityTestCase
{
    #[Test]
    public function anAncestorWithoutAScopeIsCheckedAtSystem(): void
    {
        $GLOBALS['__middag_test_capability_contexts'] = [];
        $requirements = (new AccessRequirementReader())->forAction(ScopedChildController::class, 'edit');
        $gate = new AccessGate(
            $this->authenticator(Request::create('/')),
            new MoodleCapabilityChecker(new MoodleCapabilityMap([
                'shop.view' => 'local/shop:view',
                'orders.edit' => 'local/shop:editorders',
            ])),
            AccessDefault::RequireLogin,
        );

        self::assertSame(AccessOutcome::Granted, $gate->decide($requirements, Request::create('/')));

        $asked = $GLOBALS['__middag_test_capability_contexts'];
        sort($asked);
        self::assertSame([
            ['local/shop:editorders', course::class, 5],
            // The site context (the stub of core\context\system::instance()).
            ['local/shop:view', context::class, \SITEID],
        ], $asked);
    }
}

/**
 * @internal
 */
#[Auth(capabilities: ['shop.view'])]
abstract class UnscopedAncestorController {}

/**
 * @internal
 */
final class ScopedChildController extends UnscopedAncestorController
{
    #[Auth(capabilities: ['orders.edit'], context: 'course', instanceId: 5)]
    public function edit(): Response
    {
        return new Response();
    }
}
