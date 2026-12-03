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

use Middag\Framework\Exception\MiddagAuthorizationException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Auth\CapabilityReference;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Framework\Http\Contract\ControllerInterface;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\MoodleHttpKernel;
use Middag\Moodle\Security\Attribute\Sesskey;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Middag\Moodle\Security\Contract\CapabilityInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionMethod;
use RuntimeException;
use stdClass;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * A page action that writes and returns a redirect or JSON never reaches
 * render(), so the login and capabilities its #[Auth] declares must be applied
 * by preHandle(), before the action. Each test mimics the kernel: apply the
 * route's #[Auth] flags, call preHandle(), and only then run the action.
 *
 * @internal
 */
#[CoversClass(AbstractController::class)]
final class PreHandleAuthGateTest extends TestCase
{
    #[Test]
    public function anonymousCallerNeverReachesARedirectingWriteAction(): void
    {
        $fixture = $this->fixture(loggedIn: false);

        $outcome = $this->dispatch($fixture, 'saveAndRedirect');

        self::assertSame('denied', $outcome);
        self::assertSame(0, $fixture->controller->writes);
        self::assertSame(1, $fixture->auth->requireLoginCalls);
    }

    #[Test]
    public function anonymousCallerNeverReachesAJsonWriteAction(): void
    {
        $fixture = $this->fixture(loggedIn: false);

        self::assertSame('denied', $this->dispatch($fixture, 'saveAndJson'));
        self::assertSame(0, $fixture->controller->writes);
    }

    #[Test]
    public function loggedInCallerWithoutTheCapabilityIsForbiddenBeforeTheWrite(): void
    {
        $fixture = $this->fixture(granted: []);

        self::assertSame('denied', $this->dispatch($fixture, 'saveAndRedirect'));
        self::assertSame(0, $fixture->controller->writes);
        self::assertSame([['cap/manage', ContextLevel::System, 0]], $fixture->capability->authorized);
    }

    #[Test]
    public function loggedInCallerWithTheCapabilityRunsTheWriteOnce(): void
    {
        $fixture = $this->fixture(granted: ['cap/manage']);

        self::assertSame('ok', $this->dispatch($fixture, 'saveAndJson'));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function classLevelAuthGuardsAnActionWithoutItsOwnAttribute(): void
    {
        $fixture = $this->fixture(granted: [], class: ClassLevelAuthController::class);

        self::assertSame('denied', $this->dispatch($fixture, 'save'));
        self::assertSame(0, $fixture->controller->writes);
    }

    #[Test]
    public function methodLevelAndClassLevelAuthAreJoined(): void
    {
        // The framework joins every #[Auth] on the action's path: the method's
        // capability adds to the class's, it does not replace it.
        $methodOnly = $this->fixture(granted: ['cap/method'], class: ClassLevelAuthController::class);

        self::assertSame('denied', $this->dispatch($methodOnly, 'saveWithMethodAuth'));
        self::assertSame(0, $methodOnly->controller->writes);

        $both = $this->fixture(granted: ['cap/method', 'cap/class'], class: ClassLevelAuthController::class);

        self::assertSame('ok', $this->dispatch($both, 'saveWithMethodAuth'));
        self::assertSame(1, $both->controller->writes);
    }

    #[Test]
    public function classLevelAuthOfAParentControllerIsInherited(): void
    {
        // PHP does not inherit attributes; the framework kernel resolves the
        // parent's class-level #[Auth] for a subclass that declares none.
        $fixture = $this->fixture(granted: [], class: InheritingAuthController::class);

        self::assertSame('denied', $this->dispatch($fixture, 'save'));
        self::assertSame(0, $fixture->controller->writes);

        $granted = $this->fixture(granted: ['cap/class'], class: InheritingAuthController::class);

        self::assertSame('ok', $this->dispatch($granted, 'save'));
        self::assertSame(1, $granted->controller->writes);
    }

    #[Test]
    public function publicRouteWithoutLoginRunsWithoutAnyCheck(): void
    {
        $fixture = $this->fixture(loggedIn: false, class: PublicAuthController::class);

        self::assertSame('ok', $this->dispatch($fixture, 'save'));
        self::assertSame(1, $fixture->controller->writes);
        self::assertSame(0, $fixture->auth->requireLoginCalls);
        self::assertSame([], $fixture->capability->authorized);
    }

    #[Test]
    public function routeWithoutAuthAttributeStaysOpen(): void
    {
        $fixture = $this->fixture(loggedIn: false, class: NoAuthController::class);

        self::assertSame('ok', $this->dispatch($fixture, 'save'));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function missingAuthenticationServiceFailsClosed(): void
    {
        $fixture = $this->fixture(withAuthService: false);

        self::assertSame('denied', $this->dispatch($fixture, 'saveAndRedirect'));
        self::assertSame(0, $fixture->controller->writes);
    }

    #[Test]
    public function missingCapabilityServiceFailsClosed(): void
    {
        $fixture = $this->fixture(withCapabilityService: false);

        self::assertSame('denied', $this->dispatch($fixture, 'saveAndRedirect'));
        self::assertSame(0, $fixture->controller->writes);
    }

    #[Test]
    public function requirementDefinedByClassStringIsDeniedWhenItCannotBeResolved(): void
    {
        $fixture = $this->fixture(granted: [], class: UnresolvableDefinitionController::class);

        self::assertSame('denied', $this->dispatch($fixture, 'save'));
        self::assertSame(0, $fixture->controller->writes);
    }

    #[Test]
    public function requirementDefinedByClassStringIsAuthorizedWhenItResolves(): void
    {
        $fixture = $this->fixture(granted: [], class: ResolvableDefinitionController::class);

        self::assertSame('denied', $this->dispatch($fixture, 'save'));
        self::assertSame([['cap/from-definition', ContextLevel::Course, 7]], $fixture->capability->authorized);

        $granted = $this->fixture(granted: ['cap/from-definition'], class: ResolvableDefinitionController::class);

        self::assertSame('ok', $this->dispatch($granted, 'save'));
    }

    // =========================================================================
    // Fixtures
    // =========================================================================

    #[Test]
    public function preHandleIsFinalOnBothBases(): void
    {
        self::assertTrue((new ReflectionMethod(AbstractController::class, 'preHandle'))->isFinal());
        self::assertFalse((new ReflectionMethod(AbstractApiController::class, 'preHandle'))->getDeclaringClass()->getName() === AbstractApiController::class);
    }

    #[Test]
    public function flagsSetInConfigureRouteAreEnforcedBeforeTheAction(): void
    {
        $fixture = $this->fixture(granted: [], class: ConfiguredRouteController::class);

        self::assertSame('denied', $this->dispatch($fixture, 'save'));
        self::assertSame(0, $fixture->controller->writes);
        self::assertSame([['cap/configured', ContextLevel::System, 0]], $fixture->capability->authorized);
    }

    // =========================================================================
    // A controller shared across requests
    // =========================================================================

    #[Test]
    public function sharedControllerChecksTheCapabilityAgainForTheNextRequest(): void
    {
        // The container hands out one instance: the first caller holds the
        // capability, the next one does not.
        $fixture = $this->fixture(granted: ['cap/manage']);

        self::assertSame('ok', $this->dispatchRequest($fixture, 'saveAndJson', $this->request('GET')));

        $fixture->capability->granted = [];

        self::assertSame('denied', $this->dispatchRequest($fixture, 'saveAndJson', $this->request('GET')));
        self::assertSame(1, $fixture->controller->writes);
        self::assertSame(2, $fixture->auth->requireLoginCalls);
        self::assertCount(2, $fixture->capability->authorized);
    }

    #[Test]
    public function newRequestRunsConfigureRouteAndItsChecksAgain(): void
    {
        $fixture = $this->fixture(granted: ['cap/configured'], class: ConfiguredRouteController::class);
        $fixture->controller->preHandle();

        // Another user, another request, same controller.
        $fixture->capability->granted = [];
        $fixture->controller->setRequest($this->request('GET'));

        $this->expectException(MiddagAuthorizationException::class);
        $fixture->controller->preHandle();
    }

    #[Test]
    public function capabilitySetInTheConstructorIsKeptForTheNextRequest(): void
    {
        // What the constructor sets is per class: it stays for every request.
        $fixture = $this->fixture(granted: ['cap/constructor'], class: ConstructorConfiguredController::class);

        self::assertSame('ok', $this->dispatchRequest($fixture, 'save', $this->request('GET')));

        $fixture->capability->granted = [];

        self::assertSame('denied', $this->dispatchRequest($fixture, 'save', $this->request('GET')));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function sameRequestIsCheckedOnlyOnce(): void
    {
        $fixture = $this->fixture(granted: ['cap/manage']);
        $request = $this->request('GET');

        self::assertSame('ok', $this->dispatchRequest($fixture, 'saveAndJson', $request));

        // The kernel binds the same request twice on some paths, and setForm()
        // runs preHandle() again inside the action.
        $fixture->controller->setRequest($request);
        $fixture->controller->preHandle();
        $fixture->controller->setForm(new stdClass());

        self::assertSame(1, $fixture->auth->requireLoginCalls);
        self::assertCount(1, $fixture->capability->authorized);
    }

    #[Test]
    public function sesskeyOptOutOfOneRouteDoesNotReachTheNextRoute(): void
    {
        $fixture = $this->fixture(class: MixedRoutesController::class);

        self::assertSame('ok', $this->dispatchRequest($fixture, 'writeWithoutSesskey', $this->request('POST')));
        self::assertSame('denied', $this->dispatchRequest($fixture, 'writeWithSesskey', $this->request('POST')));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function sesskeyOfOneRouteDoesNotReachARouteThatOptedOut(): void
    {
        $fixture = $this->fixture(class: MixedRoutesController::class);

        self::assertSame('ok', $this->dispatchRequest($fixture, 'writeWithSesskey', $this->request('POST', 'good')));
        self::assertSame('ok', $this->dispatchRequest($fixture, 'writeWithoutSesskey', $this->request('POST')));
        self::assertSame('denied', $this->dispatchRequest($fixture, 'writeWithSesskey', $this->request('POST', 'wrong')));
        self::assertSame(2, $fixture->controller->writes);
    }

    #[Test]
    public function loginOfOneRouteIsRequiredAgainAfterAPublicRoute(): void
    {
        $fixture = $this->fixture(loggedIn: false, class: MixedRoutesController::class);

        self::assertSame('ok', $this->dispatchRequest($fixture, 'publicWrite', $this->request('GET')));
        self::assertSame('denied', $this->dispatchRequest($fixture, 'loginWrite', $this->request('GET')));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function loginOfOneRouteDoesNotReachAPublicRoute(): void
    {
        $fixture = $this->fixture(loggedIn: false, class: MixedRoutesController::class);

        self::assertSame('denied', $this->dispatchRequest($fixture, 'loginWrite', $this->request('GET')));
        self::assertSame('ok', $this->dispatchRequest($fixture, 'publicWrite', $this->request('GET')));
        self::assertSame(1, $fixture->auth->requireLoginCalls);
    }

    #[Test]
    public function oneRequestDispatchedToASecondRouteRunsThatRoutesSesskeyCheck(): void
    {
        // An internal forward hands the same Request object to another action
        // of the shared controller: the second route's checks still run.
        $fixture = $this->fixture(class: MixedRoutesController::class);
        $request = $this->request('POST');

        self::assertSame('ok', $this->dispatchRequest($fixture, 'writeWithoutSesskey', $request));
        self::assertSame('denied', $this->dispatchRequest($fixture, 'writeWithSesskey', $request));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function oneRequestDispatchedToASecondRouteRunsThatRoutesLoginCheck(): void
    {
        $fixture = $this->fixture(loggedIn: false, class: MixedRoutesController::class);
        $request = $this->request('GET');

        self::assertSame('ok', $this->dispatchRequest($fixture, 'publicWrite', $request));
        self::assertSame('denied', $this->dispatchRequest($fixture, 'loginWrite', $request));
        self::assertSame(1, $fixture->controller->writes);
    }

    #[Test]
    public function subclassStateIsClearedThroughTheResetHook(): void
    {
        $fixture = $this->fixture(class: OwnStateController::class);
        $request = $this->request('GET');

        $fixture->controller->setRequest($request);
        $fixture->controller->seen = 'first';

        // The same Request object bound again keeps it.
        $fixture->controller->setRequest($request);
        self::assertSame('first', $fixture->controller->seen);

        // Another Request object clears it.
        $fixture->controller->setRequest($this->request('GET'));
        self::assertNull($fixture->controller->seen);

        // So does the kernel starting another route.
        $fixture->controller->seen = 'second';
        $fixture->controller->beginRoute();
        self::assertNull($fixture->controller->seen);
    }

    /**
     * Mimic HttpKernel::dispatch() for a controller the container shares:
     * bind the request, route flags, preHandle(), then the action.
     */
    private function dispatchRequest(object $fixture, string $action, Request $request): string
    {
        $fixture->controller->setContainer($fixture->container);
        $fixture->controller->setRequest($request);

        return $this->dispatch($fixture, $action);
    }

    private function request(string $method, ?string $sesskey = null): Request
    {
        return new Request(
            request: $sesskey === null ? [] : ['sesskey' => $sesskey],
            server: ['REQUEST_METHOD' => $method],
        );
    }

    /**
     * Mimic HttpKernel::dispatch(): route flags, preHandle(), then the action.
     */
    private function dispatch(object $fixture, string $action): string
    {
        $controller = $fixture->controller;
        $kernel = $this->makeKernel();

        try {
            (new ReflectionMethod($kernel, 'applyRouteAuth'))->invoke($kernel, $controller, $action);
            $controller->preHandle();
            $controller->{$action}();
        } catch (Throwable $throwable) {
            self::assertInstanceOf(Throwable::class, $throwable);

            return 'denied';
        }

        return 'ok';
    }

    /**
     * @param list<string>                                         $granted
     * @param class-string<AbstractController&ControllerInterface> $class
     */
    private function fixture(
        bool $loggedIn = true,
        array $granted = [],
        string $class = PageAuthController::class,
        bool $withAuthService = true,
        bool $withCapabilityService = true,
    ): stdClass {
        $auth = new class($loggedIn) implements AuthenticationInterface {
            public int $requireLoginCalls = 0;

            public function __construct(private readonly bool $loggedIn) {}

            public function requireLogin(?int $courseid = null, bool $autologinguest = true, bool $preventRedirect = false): void
            {
                ++$this->requireLoginCalls;
                if (!$this->loggedIn) {
                    throw new RuntimeException('redirect to login');
                }
            }

            public function isLoggedIn(): bool
            {
                return $this->loggedIn;
            }

            public function isGuest(): bool
            {
                return false;
            }

            public function requireSesskey(): void {}

            public function confirmSesskey(string $token): bool
            {
                return $token !== 'wrong';
            }
        };

        $capability = new class($granted) implements CapabilityInterface {
            /** @var list<array{0: string, 1: ContextLevel, 2: int}> */
            public array $authorized = [];

            /** @param list<string> $granted */
            public function __construct(public array $granted) {}

            public function can(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): bool
            {
                return in_array($capability, $this->granted, true);
            }

            public function authorize(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): void
            {
                $this->authorized[] = [$capability, $contextlevel, $instanceid];
                if (!$this->can($capability, $contextlevel, $instanceid, $userid)) {
                    throw new MiddagAuthorizationException('forbidden');
                }
            }
        };

        $services = [];
        if ($withAuthService) {
            $services[AuthenticationInterface::class] = $auth;
        }
        if ($withCapabilityService) {
            $services[CapabilityInterface::class] = $capability;
        }

        $container = $this->makeContainer($services);
        $controller = new $class();
        $controller->setContainer($container);
        $controller->setRequest(new Request(server: ['REQUEST_METHOD' => 'GET']));

        return (object) ['controller' => $controller, 'auth' => $auth, 'capability' => $capability, 'container' => $container];
    }

    private function makeKernel(): MoodleHttpKernel
    {
        $psr17 = new Psr17Factory();

        return new MoodleHttpKernel(
            new ContainerBuilder(),
            new RouteCollection(),
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
        );
    }

    /**
     * @param array<string, mixed> $services
     */
    private function makeContainer(array $services): ContainerInterface
    {
        return new class($services) implements ContainerInterface {
            /** @param array<string, mixed> $services */
            public function __construct(private array $services) {}

            public function get(string $id): mixed
            {
                if (!array_key_exists($id, $this->services)) {
                    throw new class('not found') extends RuntimeException implements NotFoundExceptionInterface {};
                }

                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return array_key_exists($id, $this->services);
            }
        };
    }
}

/**
 * Page controller base for the fixtures: handle() is page setup that needs a
 * Moodle runtime, and no action here renders, so it is a no-op.
 */
abstract class WriteActionController extends AbstractController
{
    public int $writes = 0;

    public function handle(): void
    {
        $this->handled = true;
    }

    public function save(): Response
    {
        ++$this->writes;

        return new Response('saved');
    }
}

final class PageAuthController extends WriteActionController
{
    #[Auth(capabilities: ['cap/manage'])]
    public function saveAndRedirect(): RedirectResponse
    {
        ++$this->writes;

        return new RedirectResponse('/done');
    }

    #[Auth(capabilities: ['cap/manage'])]
    public function saveAndJson(): JsonResponse
    {
        ++$this->writes;

        return new JsonResponse(['ok' => true]);
    }
}

#[Auth(capabilities: ['cap/class'])]
class ClassLevelAuthController extends WriteActionController
{
    #[Auth(capabilities: ['cap/method'])]
    public function saveWithMethodAuth(): Response
    {
        ++$this->writes;

        return new Response('saved');
    }
}

#[Auth(login: false)]
final class PublicAuthController extends WriteActionController {}

final class InheritingAuthController extends ClassLevelAuthController {}

final class NoAuthController extends WriteActionController {}

#[Auth(requirements: [UnresolvableDefinition::class])]
final class UnresolvableDefinitionController extends WriteActionController {}

#[Auth(requirements: [ResolvableDefinition::class])]
final class ResolvableDefinitionController extends WriteActionController {}

final class ResolvableDefinition implements CapabilityDefinitionInterface
{
    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference('cap/from-definition');
    }

    public function capabilityOptions(): array
    {
        return ['contextlevel' => 'course', 'instanceid' => 7];
    }
}

final readonly class UnresolvableDefinition implements CapabilityDefinitionInterface
{
    public function __construct(public string $required) {}

    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference('cap/unreachable');
    }

    public function capabilityOptions(): array
    {
        return [];
    }
}

/**
 * Configures its route in the configureRoute() hook instead of #[Auth].
 */
final class ConfiguredRouteController extends WriteActionController
{
    protected function configureRoute(): void
    {
        $this->setRequireLogin();
        $this->setRequireCapabilities(['cap/configured']);
    }
}

/**
 * Routes of one controller with different login and CSRF flags.
 */
final class MixedRoutesController extends WriteActionController
{
    #[Sesskey(require: false)]
    public function writeWithoutSesskey(): Response
    {
        return $this->save();
    }

    public function writeWithSesskey(): Response
    {
        return $this->save();
    }

    #[Auth(login: false)]
    public function publicWrite(): Response
    {
        return $this->save();
    }

    #[Auth]
    public function loginWrite(): Response
    {
        return $this->save();
    }
}

/**
 * Sets its capability in the constructor, once for the class.
 */
final class ConstructorConfiguredController extends WriteActionController
{
    public function __construct()
    {
        $this->setRequireCapabilities(['cap/constructor']);
    }
}

/**
 * Keeps its own per-request state and clears it through the reset hook.
 */
final class OwnStateController extends WriteActionController
{
    public ?string $seen = null;

    protected function resetRequestState(): void
    {
        parent::resetRequestState();

        $this->seen = null;
    }
}
