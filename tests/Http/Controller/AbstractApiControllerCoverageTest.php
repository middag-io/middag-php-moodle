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

use Middag\Framework\Exception\ErrorCode;
use Middag\Framework\Http\Response\ErrorEnvelope;
use Middag\Moodle\Http\Controller\AbstractApiController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coverage for the API base controller.
 *
 * The abstract controller is exercised through an anonymous concrete subclass
 * that exposes the protected methods and overrides the parent lifecycle hook
 * handle() (owned and covered by AbstractController) with a recording stand-in,
 * so the API layer's own logic — JSON envelope, error helpers — is observed in
 * isolation without a Moodle page-setup runtime.
 *
 * @internal
 */
#[CoversClass(AbstractApiController::class)]
final class AbstractApiControllerCoverageTest extends TestCase
{
    private mixed $prevDb;

    protected function setUp(): void
    {
        $this->prevDb = $GLOBALS['DB'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['DB'] = $this->prevDb;
        unset(
            $GLOBALS['__middag_test_config'],
            $GLOBALS['__middag_test_session_user'],
        );
    }

    // =========================================================================
    // isJson
    // =========================================================================

    #[Test]
    public function testIsJsonAlwaysTrue(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        self::assertTrue($controller->exposeIsJson());
    }

    // =========================================================================
    // jsonResponse (envelope)
    // =========================================================================

    #[Test]
    public function testJsonResponseWrapsScalarUnderDataKey(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeJsonResponse('hello');
        $body = $this->decode($response);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('hello', $body['data']);
        self::assertTrue($body['success']);
    }

    #[Test]
    public function testJsonResponseAddsSuccessTrueForOkArray(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $body = $this->decode($controller->exposeJsonResponse(['items' => [1, 2]]));

        self::assertTrue($body['success']);
        self::assertSame([1, 2], $body['items']);
    }

    #[Test]
    public function testJsonResponseSuccessFalseForErrorStatus(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeJsonResponse(['x' => 1], Response::HTTP_BAD_REQUEST);
        $body = $this->decode($response);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertFalse($body['success']);
    }

    #[Test]
    public function testJsonResponsePreservesExplicitSuccessKey(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $body = $this->decode($controller->exposeJsonResponse(['success' => false, 'note' => 'x']));

        self::assertFalse($body['success']);
    }

    #[Test]
    public function testJsonResponseTriggersHandleOnce(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $controller->exposeJsonResponse(['a' => 1]);
        $controller->exposeJsonResponse(['b' => 2]);

        // ensurePreHandled short-circuits after the first call (handled flag set).
        self::assertSame(1, $controller->handleCalls);
    }

    #[Test]
    public function testJsonResponseSkipsHandleWhenAlreadyHandled(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));
        $controller->markHandled();

        $controller->exposeJsonResponse(['a' => 1]);

        self::assertSame(0, $controller->handleCalls);
    }

    // =========================================================================
    // errorPage / errorResponse
    // =========================================================================

    #[Test]
    public function testErrorPageDelegatesToJsonErrorResponse(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeErrorPage('boom', Response::HTTP_BAD_REQUEST);
        $body = $this->decode($response);

        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertFalse($body['success']);
        self::assertSame('boom', $body['message']);
        self::assertSame(ErrorCode::resolve(Response::HTTP_BAD_REQUEST), $body['error']);
        self::assertArrayNotHasKey('error_code', $body);
    }

    #[Test]
    public function testErrorResponseOmitsDebugWhenNull(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $body = $this->decode($controller->exposeErrorResponse('bad', Response::HTTP_BAD_REQUEST, null));

        self::assertArrayNotHasKey('debug', $body);
    }

    #[Test]
    public function testErrorResponseIncludesDebugOnAServerErrorOfADebugRequest(): void
    {
        $request = $this->request();
        ErrorEnvelope::markDebug($request, true);
        $controller = $this->makeController($request, $this->makeContainer([]));

        $body = $this->decode($controller->exposeErrorResponse('bad', Response::HTTP_INTERNAL_SERVER_ERROR, ['trace' => 'x']));

        self::assertSame(['trace' => 'x'], $body['debug']);
    }

    #[Test]
    public function testErrorResponseOmitsDebugOnAClientErrorOrWithoutTheDebugMark(): void
    {
        $request = $this->request();
        $controller = $this->makeController($request, $this->makeContainer([]));

        $unmarked = $this->decode($controller->exposeErrorResponse('bad', Response::HTTP_INTERNAL_SERVER_ERROR, ['trace' => 'x']));
        self::assertArrayNotHasKey('debug', $unmarked);

        ErrorEnvelope::markDebug($request, true);
        $clientError = $this->decode($controller->exposeErrorResponse('bad', Response::HTTP_BAD_REQUEST, ['trace' => 'x']));
        self::assertArrayNotHasKey('debug', $clientError);
    }

    // =========================================================================
    // created / noContent / notFound / forbidden
    // =========================================================================

    #[Test]
    public function testCreatedReturns201Envelope(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeCreated(['id' => 9]);
        $body = $this->decode($response);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertTrue($body['success']);
        self::assertSame(9, $body['id']);
    }

    #[Test]
    public function testNoContentReturns204AndTriggersHandle(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeNoContent();

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame('', (string) $response->getContent());
        self::assertSame(1, $controller->handleCalls);
    }

    #[Test]
    public function testNotFoundReturns404(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeNotFound('missing');
        $body = $this->decode($response);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertSame('missing', $body['message']);
        self::assertFalse($body['success']);
    }

    #[Test]
    public function testForbiddenReturns403(): void
    {
        $controller = $this->makeController($this->request(), $this->makeContainer([]));

        $response = $controller->exposeForbidden('nope');
        $body = $this->decode($response);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('nope', $body['message']);
        self::assertFalse($body['success']);
    }

    // =========================================================================
    // Fixtures
    // =========================================================================

    /**
     * Minimal PSR-11 container backed by an id => service map.
     *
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

    /**
     * Build the concrete controller under test wired with request + container.
     */
    private function makeController(Request $request, ContainerInterface $container): object
    {
        $controller = new class extends AbstractApiController {
            public int $handleCalls = 0;

            /** Override the parent lifecycle hook with a recording stand-in. */
            public function handle(): void
            {
                ++$this->handleCalls;
                $this->handled = true;
            }

            public function exposeIsJson(): bool
            {
                return $this->isJson();
            }

            public function exposeJsonResponse(mixed $data, int $status = Response::HTTP_OK): JsonResponse
            {
                return $this->jsonResponse($data, $status);
            }

            public function exposeErrorPage(string $message, int $status = Response::HTTP_BAD_REQUEST): Response
            {
                return $this->errorPage($message, $status);
            }

            public function exposeErrorResponse(string $message, int $status = Response::HTTP_BAD_REQUEST, mixed $debug = null): JsonResponse
            {
                return $this->errorResponse($message, $status, $debug);
            }

            public function exposeCreated(mixed $data = []): JsonResponse
            {
                return $this->created($data);
            }

            public function exposeNoContent(): Response
            {
                return $this->noContent();
            }

            public function exposeNotFound(string $message = 'Resource not found'): JsonResponse
            {
                return $this->notFound($message);
            }

            public function exposeForbidden(string $message = 'Access denied'): JsonResponse
            {
                return $this->forbidden($message);
            }

            public function markHandled(): void
            {
                $this->handled = true;
            }
        };

        $controller->setRequest($request);
        $controller->setContainer($container);

        return $controller;
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $query
     */
    private function request(array $server = [], array $query = []): Request
    {
        return new Request(query: $query, server: $server);
    }

    /**
     * Decode a JSON response body into an array.
     *
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        return (array) json_decode((string) $response->getContent(), true);
    }
}
