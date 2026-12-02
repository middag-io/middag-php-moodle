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

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Http\Controller\AbstractController;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Http\MoodleHttpKernel;
use Middag\Moodle\Security\Authentication;
use Middag\Moodle\Security\Contract\AuthenticationInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * A caller who is not logged in, refused by a route's #[Auth] login check, is
 * answered by the kernel's renderer for the kind of request: the controller
 * asks Moodle not to redirect, so the refusal never ends the request inside
 * require_login().
 *
 * @internal
 */
#[CoversClass(MoodleHttpKernel::class)]
#[CoversClass(MoodleExceptionRenderer::class)]
final class LoginRefusalThroughTheKernelTest extends TestCase
{
    private mixed $prevSession;

    protected function setUp(): void
    {
        $this->prevSession = $GLOBALS['SESSION'] ?? null;
        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $GLOBALS['__middag_test_isloggedin'] = false;
    }

    protected function tearDown(): void
    {
        $GLOBALS['SESSION'] = $this->prevSession;
        unset(
            $GLOBALS['__middag_test_require_login_refuses'],
            $GLOBALS['__middag_test_require_login_redirected'],
            $GLOBALS['__middag_test_require_login'],
            $GLOBALS['__middag_test_isloggedin'],
        );
    }

    #[Test]
    public function anInertiaVisitGetsAFullVisitToTheLoginPage(): void
    {
        $response = $this->dispatch(['HTTP_X_INERTIA' => 'true']);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('https://moodle.test/login/index.php', $response->headers->get('X-Inertia-Location'));
        self::assertArrayNotHasKey('__middag_test_require_login_redirected', $GLOBALS);
    }

    #[Test]
    public function aPageRequestIsRedirectedToTheLoginPage(): void
    {
        $response = $this->dispatch([]);

        self::assertTrue($response->isRedirect('https://moodle.test/login/index.php'));
        self::assertArrayNotHasKey('__middag_test_require_login_redirected', $GLOBALS);
    }

    /**
     * @param array<string, string> $headers
     */
    private function dispatch(array $headers): Response
    {
        $container = new ContainerBuilder();
        $container->set(AuthenticationInterface::class, new Authentication());

        $routes = new RouteCollection();
        $routes->add('secure', new Route('/secure', ['_controller' => [LoginRequiredController::class, 'show']]));

        $psr17 = new Psr17Factory();
        $kernel = new MoodleHttpKernel(
            $container,
            $routes,
            new RequestContext(),
            new HttpFoundationFactory(),
            new PsrHttpFactory($psr17, $psr17, $psr17, $psr17),
            exceptionRenderer: new MoodleExceptionRenderer(new DefaultExceptionRenderer()),
        );

        $request = $psr17->createServerRequest('GET', 'https://moodle.test/secure', ['REQUEST_METHOD' => 'GET']);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader(str_replace('_', '-', substr($name, 5)), $value);
        }

        return (new HttpFoundationFactory())->createResponse($kernel->handle($request));
    }
}

/**
 * @internal
 */
final class LoginRequiredController extends AbstractController
{
    #[Auth]
    public function show(): Response
    {
        return new Response('secret');
    }
}
