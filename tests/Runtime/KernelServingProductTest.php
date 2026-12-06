<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use local_producta\route\ProxyRoute;
use local_productb\route\InvokableRoute;
use LogicException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;

require_once __DIR__ . '/Fixture/NativeRoutes.php';

/**
 * The serving product is decided from the request Moodle received, never from
 * the order in which kernels are entered: the product that owns the running
 * script, or, on `r.php`, the product that owns the route Moodle's router is
 * dispatching. Only that product's host entry is the main request.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelServingProductTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProductBComposition::install();
    }

    #[Test]
    public function theServingProductIsNotTheFirstKernelEntered(): void
    {
        $this->runAsProductA('/hello');
        $this->script->plugin('productb');
        $typesB = $this->recordRequestTypes(ProductBKernel::class);
        $typesA = $this->recordRequestTypes(ProductAKernel::class);

        ProductBKernel::handleReturning('/local/producta/index.php');
        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertFalse($typesB[0]['main']);
        self::assertTrue($typesA[0]['main']);
        self::assertSame(ProductAKernel::class, $this->servingProduct());
    }

    #[Test]
    public function aCallbackBeforeTheRouteFileDoesNotBecomeTheServingProduct(): void
    {
        $this->runAsProductA('/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);

        ProductAKernel::handleRequest(Request::create('/hello'));

        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingProduct());

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertTrue($types[1]['main']);
        self::assertSame(ProductAKernel::class, $this->servingProduct());
    }

    #[Test]
    public function theDeeperComponentServes(): void
    {
        $outer = $this->script->plugin('producta');
        $inner = $this->script->plugin('productb', $outer . '/ext/productb');
        $this->script->run($inner . '/index.php');
        $this->globalsFor('/local/producta/ext/productb/index.php', '/hello');
        $typesA = $this->recordRequestTypes(ProductAKernel::class);
        $typesB = $this->recordRequestTypes(ProductBKernel::class);

        ProductAKernel::handleReturning('/local/producta/ext/productb/index.php');
        ProductBKernel::handleReturning('/local/producta/ext/productb/index.php');

        self::assertFalse($typesA[0]['main']);
        self::assertTrue($typesB[0]['main']);
        self::assertSame(ProductBKernel::class, $this->servingProduct());
    }

    #[Test]
    public function aSiblingDirectoryWithACommonPrefixIsNotTheServingProduct(): void
    {
        $this->script->plugin('producta');
        $sibling = $this->script->plugin('productb', $this->script->root . '/local/producta2');
        $this->script->run($sibling . '/index.php');
        $this->globalsFor('/local/producta2/index.php', '/hello');
        $typesA = $this->recordRequestTypes(ProductAKernel::class);
        $typesB = $this->recordRequestTypes(ProductBKernel::class);

        ProductAKernel::handleReturning('/local/producta2/index.php');
        ProductBKernel::handleReturning('/local/producta2/index.php');

        self::assertFalse($typesA[0]['main']);
        self::assertTrue($typesB[0]['main']);
    }

    #[Test]
    public function aProductInsideAnotherProductsDirectoryServesItsOwnScript(): void
    {
        $outer = $this->script->plugin('producta');
        $this->script->plugin('productb', $outer . '/ext/productb');
        $this->script->run($outer . '/index.php');
        $this->globalsFor('/local/producta/index.php', '/hello');
        $typesA = $this->recordRequestTypes(ProductAKernel::class);
        $typesB = $this->recordRequestTypes(ProductBKernel::class);

        ProductBKernel::handleReturning('/local/producta/index.php');
        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertFalse($typesB[0]['main'], 'The product nested inside the directory does not own the outer script.');
        self::assertTrue($typesA[0]['main']);
    }

    #[Test]
    public function aNegativeAnswerIsNotRecorded(): void
    {
        $this->script->plugin('producta');
        $this->script->run($this->script->root . '/public/index.php');
        $this->globalsFor('/index.php', '/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);

        ProductAKernel::handleReturning('/index.php');

        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingProduct());

        $this->runAsProductA('/hello');
        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertTrue($types[1]['main']);
        self::assertSame(ProductAKernel::class, $this->servingProduct());
    }

    #[Test]
    public function aProxyCallOutsideTheRouterScriptIsASubRequest(): void
    {
        $this->runAsProductA('/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);
        $GLOBALS['__middag_test_dispatched_route'] = [ProxyRoute::class, 'proxy'];

        $response = $this->proxy(ProductAKernel::class, 'hello');

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingProduct());
    }

    #[Test]
    public function aProxyCallOfAnotherProductDoesNotTakeTheEntry(): void
    {
        $this->script->plugin('producta');
        $this->script->plugin('productb');
        $this->script->run($this->script->router());
        $this->globalsFor('/r.php', '/local_producta/hello');
        $typesA = $this->recordRequestTypes(ProductAKernel::class);
        $typesB = $this->recordRequestTypes(ProductBKernel::class);

        // Moodle dispatches a route of product B; A's proxy is a sub-request.
        $GLOBALS['__middag_test_dispatched_route'] = [\local_productb\route\ProxyRoute::class, 'proxy'];
        $this->proxy(ProductAKernel::class, 'hello');

        self::assertFalse($typesA[0]['main']);
        self::assertNull($this->servingProduct());

        $this->proxy(ProductBKernel::class, 'hello');

        self::assertTrue($typesB[0]['main']);
        self::assertSame(ProductBKernel::class, $this->servingProduct());

        // The entry is taken: a second call of the serving product is a sub-request.
        $this->proxy(ProductBKernel::class, 'hello');

        self::assertFalse($typesB[1]['main']);
    }

    /**
     * Every callable shape Moodle's router accepts names its declaring
     * product, with no Moodle 5.3 helper; a closure names none.
     */
    #[Test]
    #[DataProvider('routeCallableProvider')]
    public function theDispatchedCallableNamesTheServingProduct(string $shape, bool $serves): void
    {
        $this->script->plugin('producta');
        $this->script->plugin('productb');
        $this->script->run($this->script->router());
        $this->globalsFor('/r.php', '/local_productb/hello');
        $route = \local_productb\route\ProxyRoute::class;
        $GLOBALS['__middag_test_dispatched_route'] = match ($shape) {
            'class and method' => [$route, 'proxy'],
            'object and method' => [new $route(), 'proxy'],
            'Class::method' => $route . '::proxy',
            'Slim Class:method' => $route . ':proxy',
            'invokable object' => new InvokableRoute(),
            'closure' => static function (): void {},
            'unknown method' => [$route, 'missing'],
        };

        $this->proxy(ProductBKernel::class, 'hello');

        self::assertSame($serves ? ProductBKernel::class : null, $this->servingProduct());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function routeCallableProvider(): iterable
    {
        foreach (['class and method', 'object and method', 'Class::method', 'Slim Class:method', 'invokable object'] as $shape) {
            yield $shape => [$shape, true];
        }

        yield 'closure' => ['closure', false];

        yield 'unknown method' => ['unknown method', false];
    }

    #[Test]
    public function handleReturningOnTheEntryScriptIsTheHostEntry(): void
    {
        $this->runAsProductA('/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertTrue($types[0]['main']);
    }

    #[Test]
    public function aSymlinkedPluginDirectoryStillServes(): void
    {
        $real = $this->script->root . '/real/producta';
        mkdir($real, 0o777, true);
        $link = $this->script->root . '/local/producta';
        symlink($real, $link);
        $this->script->plugin('producta', $link);
        $this->script->run($real . '/index.php');
        $this->globalsFor('/local/producta/index.php', '/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertTrue($types[0]['main']);
    }

    #[Test]
    public function aModulePluginEntryIsServedByItsProduct(): void
    {
        $this->script->plugin('producta');
        $module = $this->script->plugin('producta_module');
        $this->script->run($module . '/index.php');
        $this->globalsFor('/local/producta_module/index.php', '/hello');
        $typesA = $this->recordRequestTypes(ProductAKernel::class);
        $typesB = $this->recordRequestTypes(ProductBKernel::class);

        ProductBKernel::handleReturning('/local/producta_module/index.php');
        ProductAKernel::handleReturning('/local/producta_module/index.php');

        self::assertFalse($typesB[0]['main']);
        self::assertTrue($typesA[0]['main']);
    }

    #[Test]
    public function aRequestOfNoProductHasNoMainRequest(): void
    {
        $this->script->plugin('producta');
        $this->script->run($this->script->root . '/public/index.php');
        $this->globalsFor('/index.php', '/hello');
        $types = $this->recordRequestTypes(ProductAKernel::class);

        ProductAKernel::handleReturning('/index.php');
        ProductAKernel::handleRequest(Request::create('/hello'));

        self::assertSame([false, false], array_column($types->getArrayCopy(), 'main'));
        self::assertNull($this->servingProduct());
    }

    #[Test]
    public function aNoProductResponseThatUsedTheSessionIsPrivate(): void
    {
        $this->script->run($this->script->root . '/public/index.php');

        $response = ProductAKernel::handleRequest(Request::create('/session'));

        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function aNoProductResponseThatTookAVerifierTokenIsPrivate(): void
    {
        $this->script->run($this->script->root . '/public/index.php');

        $response = ProductAKernel::handleRequest(Request::create('/token'));

        self::assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'));

        $plain = ProductAKernel::handleRequest(Request::create('/hello'));

        self::assertStringNotContainsString('must-revalidate', (string) $plain->headers->get('Cache-Control'), 'A response that used no session and took no token stays as it is.');
    }

    #[Test]
    public function aSubRequestStillHasItsSession(): void
    {
        $this->runAsProductA('/hello');
        ProductAKernel::handleReturning('/local/producta/index.php');

        $response = ProductBKernel::handleRequest(Request::create('/echo'));
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($echo['session']);
        self::assertNotContains('_middag_csrf_token', $echo['attributes']);

        $session = ProductBKernel::get('middag.session');
        self::assertInstanceOf(Session::class, $session);
        self::assertSame([], $session->getFlashBag()->peekAll());
    }

    #[Test]
    public function aNestedHandleOfTheServingProductIsASubRequest(): void
    {
        $this->runAsProductA('/nested');
        $types = $this->recordRequestTypes(ProductAKernel::class);
        EntryController::$inside = static function (Request $request): Response {
            ProductAKernel::handleRequest(Request::create('/hello'));
            $_SERVER['REQUEST_URI'] = '/local/producta/index.php/hello';
            $_SERVER['PHP_SELF'] = '/local/producta/index.php/hello';

            return ProductAKernel::handleReturning('/local/producta/index.php');
        };

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertSame([true, false, false], array_column($types->getArrayCopy(), 'main'));
        self::assertSame(['/nested', '/hello', '/hello'], array_column($types->getArrayCopy(), 'path'));
    }

    #[Test]
    public function anEmittingHandleOutsideTheEntryThrows(): void
    {
        $this->runAsProductA('/nested');

        try {
            ProductBKernel::handle('/local/producta/index.php');
            self::fail('A product that does not serve cannot emit.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('handle()', $logicException->getMessage());
        }

        $caught = null;
        EntryController::$inside = static function () use (&$caught): Response {
            try {
                ProductAKernel::handle('/local/producta/index.php');
            } catch (LogicException $logicException) {
                $caught = $logicException;
            }

            return new Response('inside');
        };

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertInstanceOf(LogicException::class, $caught, 'Inside the entry a second handle() throws.');
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function proxy(string $kernel, string $path): ResponseInterface
    {
        $psr17 = new Psr17Factory();
        $request = $psr17->createServerRequest('GET', 'https://moodle.example/r.php/local_producta/' . $path, [
            'SCRIPT_NAME' => '/r.php',
            'SCRIPT_FILENAME' => $this->script->router(),
        ]);

        return RouterBridgeSupport::proxyRequest($kernel, $request, $psr17->createResponse(), $path);
    }

    private function servingProduct(): ?string
    {
        $slot = new ReflectionProperty(Kernel::class, 'servingProduct');

        $value = $slot->getValue();

        return \is_string($value) ? $value : null;
    }
}
