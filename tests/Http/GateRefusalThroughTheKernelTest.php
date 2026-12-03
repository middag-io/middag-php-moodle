<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use Middag\Framework\Exception\MiddagAuthorizationException;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Domain\Context\Enum\ContextLevel;
use Middag\Moodle\Http\Controller\AbstractApiController;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Http\MoodleHttpKernel;
use Middag\Moodle\Security\Authentication;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Middag\Moodle\Security\Contract\CapabilityInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionMethod;
use stdClass;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The refusals of the adapter's own gate (a missing capability, a wrong CSRF
 * token, an API caller who is not logged in) reach the kernel's renderer as
 * framework exceptions. They must be answered as Moodle refusals: the
 * permission page or 403 `forbidden`, and the login branch or 401
 * `unauthenticated`, never the generic `framework_error`.
 *
 * @internal
 */
#[CoversClass(MoodleHttpKernel::class)]
#[CoversClass(MoodleExceptionRenderer::class)]
final class GateRefusalThroughTheKernelTest extends TestCase
{
    /** The sesskey the test bootstrap's sesskey() stub returns. */
    private const string VALID_SESSKEY = 'sesskeytest';

    private mixed $prevSession;

    private mixed $prevOutput;

    protected function setUp(): void
    {
        $this->prevSession = $GLOBALS['SESSION'] ?? null;
        $this->prevOutput = $GLOBALS['OUTPUT'] ?? null;
        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['OUTPUT'] = new class {
            public function fatal_error($message, $moreinfourl, $link, $backtrace, $debuginfo = null, $errorcode = ''): string
            {
                return '<moodle-error-page code="' . $errorcode . '">' . $message . '</moodle-error-page>';
            }
        };
        $GLOBALS['__middag_test_isloggedin'] = true;
    }

    protected function tearDown(): void
    {
        $GLOBALS['SESSION'] = $this->prevSession;
        $GLOBALS['OUTPUT'] = $this->prevOutput;
        unset(
            $GLOBALS['__middag_test_isloggedin'],
        );
    }

    #[Test]
    public function aBrowserWithoutTheRouteCapabilityGetsMoodlesPermissionPage(): void
    {
        $response = $this->dispatch('GET', '/capability', []);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('<moodle-error-page code="accessdenied">', (string) $response->getContent());
        self::assertStringNotContainsString('Missing capability', (string) $response->getContent());
    }

    #[Test]
    public function aJsonCallerWithoutTheRouteCapabilityGetsForbidden(): void
    {
        $response = $this->dispatch('GET', '/capability', ['Accept' => 'application/json']);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->errorCode($response));
    }

    #[Test]
    public function aWrongCsrfTokenIsForbidden(): void
    {
        $response = $this->dispatch('POST', '/csrf', ['Accept' => 'application/json'], token: 'wrong');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->errorCode($response));
    }

    #[Test]
    public function aBrowserWithAWrongCsrfTokenGetsTheSesskeyPageWithoutTheGateMessage(): void
    {
        $response = $this->dispatch('POST', '/csrf', [], token: 'wrong');

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('<moodle-error-page code="invalidsesskey">', (string) $response->getContent());
        self::assertStringNotContainsString('[error/invalidsesskey]', (string) $response->getContent());
    }

    #[Test]
    public function aValidCsrfTokenReachesTheAction(): void
    {
        $response = $this->dispatch('POST', '/csrf', ['Accept' => 'application/json']);

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function anApiCallerWhoIsNotLoggedInGetsUnauthenticated(): void
    {
        $GLOBALS['__middag_test_isloggedin'] = false;

        $response = $this->dispatch('GET', '/api', ['Accept' => 'application/json']);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthenticated', $this->errorCode($response));
    }

    #[Test]
    public function anApiCallerAcceptingAnythingGetsUnauthenticatedAndNoReturnUrl(): void
    {
        // curl and most HTTP libraries send Accept: */*; a token client must
        // get 401, never a redirect to the login page.
        $GLOBALS['__middag_test_isloggedin'] = false;

        $response = $this->dispatch('GET', '/api', ['Accept' => '*/*']);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthenticated', $this->errorCode($response));
        self::assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);
    }

    #[Test]
    public function anApiCallerWithoutHeadersGetsUnauthenticated(): void
    {
        $GLOBALS['__middag_test_isloggedin'] = false;

        $response = $this->dispatch('GET', '/api', []);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthenticated', $this->errorCode($response));
        self::assertObjectNotHasProperty('wantsurl', $GLOBALS['SESSION']);
    }

    #[Test]
    public function aLoggedInSessionPostToAPublicApiRouteWithoutTheTokenIsForbidden(): void
    {
        $response = $this->dispatch('POST', '/public', ['Accept' => 'application/json'], token: null);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->errorCode($response));
    }

    #[Test]
    public function aPostToAPublicApiRouteWithoutASessionNeedsNoToken(): void
    {
        $GLOBALS['__middag_test_isloggedin'] = false;

        $response = $this->dispatch('POST', '/public', ['Accept' => 'application/json'], token: null);

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function aControllerSharedByTheContainerIsCheckedAgainForTheNextRequest(): void
    {
        // One kernel, one container, one controller instance: the first caller
        // holds the capability, the next one does not.
        $capability = new SwitchableCapabilityChecker();
        $capability->granted = true;

        $container = new ContainerBuilder();
        $container->set(AuthenticationInterface::class, new Authentication());
        $container->set(CapabilityInterface::class, $capability);
        $container->set(SharedCapabilityController::class, new SharedCapabilityController());

        $routes = new RouteCollection();
        $routes->add('shared', new Route('/shared', ['_controller' => [SharedCapabilityController::class, 'show']]));

        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            $container,
            $routes,
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
            exceptionRenderer: new MoodleExceptionRenderer(new DefaultExceptionRenderer()),
        );
        $request = static fn (): ServerRequestInterface => $psr17->createServerRequest('GET', 'https://moodle.test/shared', ['REQUEST_METHOD' => 'GET'])
            ->withHeader('Accept', 'application/json');

        $first = (new HttpFoundationFactory())->createResponse($kernel->handle($request()));
        self::assertSame(200, $first->getStatusCode());

        $capability->granted = false;
        $second = (new HttpFoundationFactory())->createResponse($kernel->handle($request()));

        self::assertSame(403, $second->getStatusCode());
        self::assertSame('forbidden', $this->errorCode($second));
        self::assertSame(2, $capability->checks);
    }

    #[Test]
    public function oneRequestObjectDispatchedTwiceIsCheckedAgain(): void
    {
        // A kernel subclass that forwards the same Request object through
        // handleSymfony() again still runs the route's checks the second time.
        $capability = new SwitchableCapabilityChecker();
        $capability->granted = true;

        $container = new ContainerBuilder();
        $container->set(AuthenticationInterface::class, new Authentication());
        $container->set(CapabilityInterface::class, $capability);
        $container->set(SharedCapabilityController::class, new SharedCapabilityController());

        $routes = new RouteCollection();
        $routes->add('shared', new Route('/shared', ['_controller' => [SharedCapabilityController::class, 'show']]));

        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            $container,
            $routes,
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
            exceptionRenderer: new MoodleExceptionRenderer(new DefaultExceptionRenderer()),
        );
        $request = Request::create('https://moodle.test/shared', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
        $handleSymfony = new ReflectionMethod($kernel, 'handleSymfony');

        $first = $handleSymfony->invoke($kernel, $request);
        self::assertInstanceOf(Response::class, $first);
        self::assertSame(200, $first->getStatusCode());

        $capability->granted = false;
        $second = $handleSymfony->invoke($kernel, $request);

        self::assertInstanceOf(Response::class, $second);
        self::assertSame(403, $second->getStatusCode());
        self::assertSame(2, $capability->checks);
    }

    private function errorCode(Response $response): ?string
    {
        $data = json_decode((string) $response->getContent(), true);

        return is_array($data) && is_string($data['error'] ?? null) ? $data['error'] : null;
    }

    /**
     * @param array<string, string> $headers
     */
    private function dispatch(string $method, string $path, array $headers, ?string $token = self::VALID_SESSKEY): Response
    {
        $container = new ContainerBuilder();
        $container->set(AuthenticationInterface::class, new Authentication());
        $container->set(CapabilityInterface::class, new DenyingCapabilityChecker());

        $routes = new RouteCollection();
        $routes->add('capability', new Route('/capability', ['_controller' => [CapabilityRequiredController::class, 'show']]));
        $routes->add('csrf', new Route('/csrf', ['_controller' => [CsrfProtectedController::class, 'save']]));
        $routes->add('api', new Route('/api', ['_controller' => [LoginRequiredApiController::class, 'show']]));
        $routes->add('public', new Route('/public', ['_controller' => [PublicApiController::class, 'receive']]));

        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            $container,
            $routes,
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
            exceptionRenderer: new MoodleExceptionRenderer(new DefaultExceptionRenderer()),
        );

        $request = $psr17->createServerRequest($method, 'https://moodle.test' . $path, ['REQUEST_METHOD' => $method]);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($token !== null && $method === 'POST') {
            $request = $request->withHeader('X-CSRF-Token', $token);
        }

        return (new HttpFoundationFactory())->createResponse($kernel->handle($request));
    }
}

/**
 * @internal
 */
final class CapabilityRequiredController extends AbstractController
{
    #[Auth(capabilities: ['moodle/site:config'])]
    public function show(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }
}

/**
 * @internal
 */
final class CsrfProtectedController extends AbstractController
{
    #[Auth]
    public function save(): JsonResponse
    {
        return new JsonResponse(['saved' => true]);
    }
}

/**
 * @internal
 */
final class LoginRequiredApiController extends AbstractApiController
{
    #[Auth]
    public function show(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }
}

/**
 * @internal
 */
final class PublicApiController extends AbstractApiController
{
    public function receive(): JsonResponse
    {
        return new JsonResponse(['received' => true]);
    }

    /** Page setup needs a Moodle runtime; the gate does not. */
    public function handle(): void {}

    /** A public endpoint (a webhook receiver): no login, its own secret check. */
    protected function requiresAuthentication(): bool
    {
        return false;
    }
}

/**
 * Refuses every capability the way the Moodle checker does: with the
 * framework's authorization exception.
 *
 * @internal
 */
final class DenyingCapabilityChecker implements CapabilityInterface
{
    public function can(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): bool
    {
        return false;
    }

    public function authorize(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): void
    {
        throw new MiddagAuthorizationException('Missing capability: ' . $capability);
    }
}

/**
 * @internal
 */
final class SharedCapabilityController extends AbstractController
{
    #[Auth(capabilities: ['moodle/site:config'])]
    public function show(): JsonResponse
    {
        return new JsonResponse(['ok' => true]);
    }
}

/**
 * Grants or refuses every capability, as the test sets it.
 *
 * @internal
 */
final class SwitchableCapabilityChecker implements CapabilityInterface
{
    public bool $granted = false;

    public int $checks = 0;

    public function can(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): bool
    {
        return $this->granted;
    }

    public function authorize(string $capability, ContextLevel $contextlevel = ContextLevel::System, int $instanceid = 0, ?int $userid = null): void
    {
        ++$this->checks;

        if (!$this->granted) {
            throw new MiddagAuthorizationException('Missing capability: ' . $capability);
        }
    }
}
