<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use LogicException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Moodle\Http\Contract\MoodleControllerInterface;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\MoodleHttpKernel;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionMethod;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * Only the adapter's base controller enforces #[Auth] (its preHandle() applies
 * the login, capability and CSRF gates). A controller that declares #[Auth]
 * anywhere on its path without extending the base is refused when the route is
 * dispatched, instead of running unchecked.
 *
 * @internal
 */
#[CoversClass(MoodleHttpKernel::class)]
final class MoodleHttpKernelAuthBaseTest extends TestCase
{
    /**
     * @param class-string $controller
     */
    #[Test]
    #[DataProvider('controllersOutsideTheBase')]
    public function aControllerOutsideTheBaseThatDeclaresAuthIsRefused(string $controller): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declares #[Auth], but only controllers that extend ' . AbstractController::class . ' enforce it');

        $this->applyRouteAuth(new $controller(), 'act');
    }

    /**
     * @return iterable<string, array{0: class-string}>
     */
    public static function controllersOutsideTheBase(): iterable
    {
        yield 'on the class' => [OwnControllerAuthOnClass::class];

        yield 'on the method' => [OwnControllerAuthOnMethod::class];

        yield 'on an ancestor' => [OwnControllerAuthOnAncestor::class];

        yield 'in a trait' => [OwnControllerAuthInTrait::class];

        yield 'on a trait method aliased to the action' => [OwnControllerAuthOnAliasedTraitMethod::class];

        yield 'on a trait method aliased inside a nested trait' => [OwnControllerAuthOnNestedAlias::class];
    }

    #[Test]
    public function aControllerOfTheBaseThatDeclaresAuthPasses(): void
    {
        $controller = new BaseControllerWithAuth();

        $this->applyRouteAuth($controller, 'act');

        self::assertTrue($controller->loginRequired());
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function aControllerOutsideTheBaseWithoutAuthPasses(): void
    {
        $this->applyRouteAuth(new OwnControllerWithoutAuth(), 'act');
    }

    private function applyRouteAuth(object $controller, string $method): void
    {
        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            new ContainerBuilder(),
            new RouteCollection(),
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
        );

        (new ReflectionMethod($kernel, 'applyRouteAuth'))->invoke($kernel, $controller, $method);
    }
}

/**
 * A controller that implements the contract itself instead of extending the base.
 *
 * @internal
 */
trait OwnMoodleControllerMethods
{
    public function handle(): void {}

    public function setContainer(ContainerInterface $container): void {}

    public function setRequest(Request $request): void {}

    public function preHandle(): void {}

    public function setRequireLogin(): void {}

    public function setRequireCapabilities(array $capabilities, mixed $context = null, int $instanceId = 0): void {}

    public function setRequireCapabilityRequirements(array $requirements): void {}

    public function setRequireSesskey(bool $require = true): void {}
}

/** @internal */
#[Auth(capabilities: ['local/example:view'])]
final class OwnControllerAuthOnClass implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    public function act(): void {}
}

/** @internal */
final class OwnControllerAuthOnMethod implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    #[Auth]
    public function act(): void {}
}

/** @internal */
#[Auth]
abstract class OwnControllerAncestorWithAuth implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;
}

/** @internal */
final class OwnControllerAuthOnAncestor extends OwnControllerAncestorWithAuth
{
    public function act(): void {}
}

/** @internal */
trait GuardedAction
{
    #[Auth]
    public function act(): void {}
}

/** @internal */
final class OwnControllerAuthInTrait implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    use GuardedAction;
}

/** @internal */
final class OwnControllerWithoutAuth implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    public function act(): void {}
}

/** @internal */
#[Auth]
final class BaseControllerWithAuth extends AbstractController
{
    public function act(): void {}

    public function loginRequired(): bool
    {
        return $this->requireLogin;
    }
}

/** @internal */
trait GuardedUnderAnotherName
{
    #[Auth]
    public function guarded(): void {}
}

/** @internal */
final class OwnControllerAuthOnAliasedTraitMethod implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    use GuardedUnderAnotherName {
        guarded as ACT;
    }

    public function act(): void {}
}

/** @internal */
trait AliasingTrait
{
    use GuardedUnderAnotherName {
        guarded as act;
    }
}

/** @internal */
final class OwnControllerAuthOnNestedAlias implements MoodleControllerInterface
{
    use OwnMoodleControllerMethods;

    use AliasingTrait;

    public function act(): void {}
}
