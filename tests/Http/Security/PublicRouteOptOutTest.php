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

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\AccessSource;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;

/**
 * A route is public only by `#[Auth(login: false)]` in the body of the
 * concrete controller class.
 *
 * @internal
 */
#[CoversClass(MoodleAuthenticator::class)]
#[RunTestsInSeparateProcesses]
final class PublicRouteOptOutTest extends AccessTestCase
{
    #[Test]
    public function onlyTheConcreteBodyPublishesARoute(): void
    {
        $reader = new AccessRequirementReader();

        self::assertSame(AccessSource::OptOut, $reader->forAction(OwnOptOutController::class, 'show')->source);
        self::assertSame(AccessSource::OptOut, $reader->forAction(ClassOptOutPageController::class, 'show')->source);
        self::assertNotSame(AccessSource::OptOut, $reader->forAction(InheritedOptOutController::class, 'show')->source);
        self::assertNotSame(AccessSource::OptOut, $reader->forAction(InheritedClassOptOutController::class, 'show')->source);
        self::assertNotSame(AccessSource::OptOut, $reader->forAction(TraitOptOutPageController::class, 'show')->source);

        // Through the kernel: the declared opt-out answers a visitor, the
        // undeclared route sends them to the login page.
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        self::assertSame(200, $this->serve('/page/open')->getStatusCode());
        self::assertSame(303, $this->serve('/page/undeclared')->getStatusCode());
    }
}

/**
 * @internal
 */
class OwnOptOutController extends AbstractController
{
    #[Auth(login: false)]
    public function show(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
#[Auth(login: false)]
class ClassOptOutPageController extends AbstractController
{
    public function show(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
final class InheritedOptOutController extends OwnOptOutController {}

/**
 * @internal
 */
final class InheritedClassOptOutController extends ClassOptOutPageController {}

/**
 * @internal
 */
trait PublicShowTrait
{
    #[Auth(login: false)]
    public function show(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
final class TraitOptOutPageController extends AbstractController
{
    use PublicShowTrait;
}
