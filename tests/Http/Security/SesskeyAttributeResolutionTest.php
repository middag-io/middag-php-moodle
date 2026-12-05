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

use LogicException;
use Middag\Framework\Http\Attribute\Csrf;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Http\Security\SesskeyDeclarationReader;
use Middag\Moodle\Security\Attribute\Sesskey;
use Middag\Moodle\Tests\Http\Security\Fixture\SecurityTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `#[Sesskey]` follows the path rule of `#[Auth(login: false)]`: the opt-out
 * counts only in the body of the concrete controller.
 *
 * @internal
 */
#[CoversClass(SesskeyDeclarationReader::class)]
#[CoversClass(MoodleSesskeyVerifier::class)]
final class SesskeyAttributeResolutionTest extends SecurityTestCase
{
    #[Test]
    public function theOptOutCountsOnlyInTheConcreteBody(): void
    {
        $reader = new SesskeyDeclarationReader();

        self::assertTrue($reader->optsOutFor(OptOutController::class, 'ownMethod'));
        self::assertFalse($reader->optsOutFor(OptOutController::class, 'classLevel'));
        self::assertTrue($reader->optsOutFor(ClassOptOutController::class, 'plain'));

        // On an ancestor, in a trait, or on an inherited method: ignored.
        self::assertFalse($reader->optsOutFor(InheritsOptOutController::class, 'plain'));
        self::assertFalse($reader->optsOutFor(InheritsMethodOptOutController::class, 'ownMethod'));
        self::assertFalse($reader->optsOutFor(TraitOptOutController::class, 'fromTrait'));
        self::assertFalse($reader->optsOutFor(TraitOptOutController::class, 'plain'));

        // The verifier refuses a POST without the sesskey wherever the opt-out does not count.
        $verifier = new MoodleSesskeyVerifier($this->authenticator(Request::create('/')));
        self::assertTrue($verifier->isRequestValid($this->post([OptOutController::class, 'ownMethod']), 'middag'));
        self::assertFalse($verifier->isRequestValid($this->post([InheritsMethodOptOutController::class, 'ownMethod']), 'middag'));
        self::assertFalse($verifier->isRequestValid($this->post(TraitOptOutController::class . '::fromTrait'), 'middag'));
    }

    #[Test]
    public function methodOptOutWinsAndClassOptOutYields(): void
    {
        $reader = new SesskeyDeclarationReader();

        // On the executed method the opt-out wins over a class that requires the check.
        self::assertTrue($reader->optsOutFor(RequiringClassController::class, 'optedOut'));
        self::assertFalse($reader->optsOutFor(RequiringClassController::class, 'plain'));

        // On the class it yields to a declaration of the action that requires it.
        self::assertTrue($reader->optsOutFor(ClassOptOutController::class, 'plain'));
        self::assertFalse($reader->optsOutFor(ClassOptOutController::class, 'requiring'));
        self::assertFalse($reader->optsOutFor(ClassOptOutUnderRequiringAncestor::class, 'plain'));
    }

    #[Test]
    public function theNeutralOptOutFollowsTheSameRule(): void
    {
        $reader = new AccessRequirementReader();

        self::assertTrue($reader->forAction(NeutralOptOutController::class, 'ownMethod')->csrfExempt);
        self::assertFalse($reader->forAction(InheritsNeutralOptOutController::class, 'ownMethod')->csrfExempt);
        self::assertFalse($reader->forAction(InheritsNeutralOptOutController::class, 'plain')->csrfExempt);
    }

    #[Test]
    public function aDeclarationOutsideTheBaseThrowsALogicException(): void
    {
        $verifier = new MoodleSesskeyVerifier($this->authenticator(Request::create('/')));

        // The verifier honours no opt-out declared there: the refusal propagates.
        try {
            $verifier->isRequestValid($this->post([ForeignController::class, 'receive']), 'middag');
            self::fail('#[Sesskey] outside the adapter base was honoured.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString(ForeignController::class . '::receive()', $logicException->getMessage());
        }

        // A plain controller without #[Sesskey] is not an error.
        self::assertFalse((new SesskeyDeclarationReader())->optsOutFor(PlainForeignController::class, 'receive'));
    }

    /**
     * @param array{0: class-string, 1: string}|string $controller
     */
    private function post(array|string $controller): Request
    {
        $request = Request::create('https://moodle.example/x', 'POST');
        $request->attributes->set('_controller', $controller);

        return $request;
    }
}

/**
 * @internal
 */
trait OptOutTrait
{
    #[Sesskey(require: false)]
    public function fromTrait(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
class OptOutController extends AbstractController
{
    #[Sesskey(require: false)]
    public function ownMethod(): Response
    {
        return new Response();
    }

    public function classLevel(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
#[Sesskey(require: false)]
class ClassOptOutController extends AbstractController
{
    public function plain(): Response
    {
        return new Response();
    }

    #[Sesskey]
    public function requiring(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
final class InheritsOptOutController extends ClassOptOutController {}

/**
 * @internal
 */
final class InheritsMethodOptOutController extends OptOutController {}

/**
 * @internal
 */
final class TraitOptOutController extends AbstractController
{
    use OptOutTrait;

    #[Sesskey]
    public function plain(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
#[Sesskey]
class RequiringClassController extends AbstractController
{
    #[Sesskey(require: false)]
    public function optedOut(): Response
    {
        return new Response();
    }

    public function plain(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
#[Sesskey(require: false)]
final class ClassOptOutUnderRequiringAncestor extends RequiringClassController {}

/**
 * @internal
 */
#[Csrf(disabled: true)]
class NeutralOptOutController extends AbstractController
{
    #[Csrf(disabled: true)]
    public function ownMethod(): Response
    {
        return new Response();
    }

    public function plain(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
final class InheritsNeutralOptOutController extends NeutralOptOutController {}

/**
 * @internal
 */
final class ForeignController
{
    #[Sesskey(require: false)]
    public function receive(): Response
    {
        return new Response();
    }
}

/**
 * @internal
 */
final class PlainForeignController
{
    public function receive(): Response
    {
        return new Response();
    }
}
