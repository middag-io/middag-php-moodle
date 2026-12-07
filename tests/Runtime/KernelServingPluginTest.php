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

use local_plugina\route\ProxyRoute;
use local_pluginb\route\InvokableRoute;
use LogicException;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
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
 * The serving plugin is decided from the request Moodle received, never from
 * the order in which kernels are entered: the plugin that owns the running
 * script, or, on `r.php`, the plugin that owns the route Moodle's router is
 * dispatching. Only that plugin's host entry is the main request.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelServingPluginTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PluginBComposition::install();
    }

    #[Test]
    public function theServingPluginIsNotTheFirstKernelEntered(): void
    {
        $this->runAsPluginA('/hello');
        $this->script->plugin('pluginb');
        $typesB = $this->recordRequestTypes(PluginBKernel::class);
        $typesA = $this->recordRequestTypes(PluginAKernel::class);

        PluginBKernel::handleReturning('/local/plugina/index.php');
        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertFalse($typesB[0]['main']);
        self::assertTrue($typesA[0]['main']);
        self::assertSame(PluginAKernel::class, $this->servingPlugin());
    }

    #[Test]
    public function aCallbackBeforeTheRouteFileDoesNotBecomeTheServingPlugin(): void
    {
        $this->runAsPluginA('/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);

        PluginAKernel::handleRequest(Request::create('/hello'));

        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingPlugin());

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertTrue($types[1]['main']);
        self::assertSame(PluginAKernel::class, $this->servingPlugin());
    }

    #[Test]
    public function theDeeperComponentServes(): void
    {
        $outer = $this->script->plugin('plugina');
        $inner = $this->script->plugin('pluginb', $outer . '/ext/pluginb');
        $this->script->run($inner . '/index.php');
        $this->globalsFor('/local/plugina/ext/pluginb/index.php', '/hello');
        $typesA = $this->recordRequestTypes(PluginAKernel::class);
        $typesB = $this->recordRequestTypes(PluginBKernel::class);

        PluginAKernel::handleReturning('/local/plugina/ext/pluginb/index.php');
        PluginBKernel::handleReturning('/local/plugina/ext/pluginb/index.php');

        self::assertFalse($typesA[0]['main']);
        self::assertTrue($typesB[0]['main']);
        self::assertSame(PluginBKernel::class, $this->servingPlugin());
    }

    #[Test]
    public function aSiblingDirectoryWithACommonPrefixIsNotTheServingPlugin(): void
    {
        $this->script->plugin('plugina');
        $sibling = $this->script->plugin('pluginb', $this->script->root . '/local/plugina2');
        $this->script->run($sibling . '/index.php');
        $this->globalsFor('/local/plugina2/index.php', '/hello');
        $typesA = $this->recordRequestTypes(PluginAKernel::class);
        $typesB = $this->recordRequestTypes(PluginBKernel::class);

        PluginAKernel::handleReturning('/local/plugina2/index.php');
        PluginBKernel::handleReturning('/local/plugina2/index.php');

        self::assertFalse($typesA[0]['main']);
        self::assertTrue($typesB[0]['main']);
    }

    #[Test]
    public function aPluginInsideAnotherPluginsDirectoryServesItsOwnScript(): void
    {
        $outer = $this->script->plugin('plugina');
        $this->script->plugin('pluginb', $outer . '/ext/pluginb');
        $this->script->run($outer . '/index.php');
        $this->globalsFor('/local/plugina/index.php', '/hello');
        $typesA = $this->recordRequestTypes(PluginAKernel::class);
        $typesB = $this->recordRequestTypes(PluginBKernel::class);

        PluginBKernel::handleReturning('/local/plugina/index.php');
        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertFalse($typesB[0]['main'], 'The plugin nested inside the directory does not own the outer script.');
        self::assertTrue($typesA[0]['main']);
    }

    #[Test]
    public function aNegativeAnswerIsNotRecorded(): void
    {
        $this->script->plugin('plugina');
        $this->script->run($this->script->root . '/public/index.php');
        $this->globalsFor('/index.php', '/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);

        PluginAKernel::handleReturning('/index.php');

        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingPlugin());

        $this->runAsPluginA('/hello');
        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertTrue($types[1]['main']);
        self::assertSame(PluginAKernel::class, $this->servingPlugin());
    }

    #[Test]
    public function aProxyCallOutsideTheRouterScriptIsASubRequest(): void
    {
        $this->runAsPluginA('/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);
        $GLOBALS['__middag_test_dispatched_route'] = [ProxyRoute::class, 'proxy'];

        $response = $this->proxy(PluginAKernel::class, 'hello');

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($types[0]['main']);
        self::assertNull($this->servingPlugin());
    }

    #[Test]
    public function aProxyCallOfAnotherPluginDoesNotTakeTheEntry(): void
    {
        $this->script->plugin('plugina');
        $this->script->plugin('pluginb');
        $this->script->run($this->script->router());
        $this->globalsFor('/r.php', '/local_plugina/hello');
        $typesA = $this->recordRequestTypes(PluginAKernel::class);
        $typesB = $this->recordRequestTypes(PluginBKernel::class);

        // Moodle dispatches a route of plugin B; A's proxy is a sub-request.
        $GLOBALS['__middag_test_dispatched_route'] = [\local_pluginb\route\ProxyRoute::class, 'proxy'];
        $this->proxy(PluginAKernel::class, 'hello');

        self::assertFalse($typesA[0]['main']);
        self::assertNull($this->servingPlugin());

        $this->proxy(PluginBKernel::class, 'hello');

        self::assertTrue($typesB[0]['main']);
        self::assertSame(PluginBKernel::class, $this->servingPlugin());

        // The entry is taken: a second call of the serving plugin is a sub-request.
        $this->proxy(PluginBKernel::class, 'hello');

        self::assertFalse($typesB[1]['main']);
    }

    /**
     * Every callable shape Moodle's router accepts names its declaring
     * plugin, with no Moodle 5.3 helper; a closure names none.
     */
    #[Test]
    #[DataProvider('routeCallableProvider')]
    public function theDispatchedCallableNamesTheServingPlugin(string $shape, bool $serves): void
    {
        $this->script->plugin('plugina');
        $this->script->plugin('pluginb');
        $this->script->run($this->script->router());
        $this->globalsFor('/r.php', '/local_pluginb/hello');
        $route = \local_pluginb\route\ProxyRoute::class;
        $GLOBALS['__middag_test_dispatched_route'] = match ($shape) {
            'class and method' => [$route, 'proxy'],
            'object and method' => [new $route(), 'proxy'],
            'Class::method' => $route . '::proxy',
            'Slim Class:method' => $route . ':proxy',
            'invokable object' => new InvokableRoute(),
            'closure' => static function (): void {},
            'unknown method' => [$route, 'missing'],
        };

        $this->proxy(PluginBKernel::class, 'hello');

        self::assertSame($serves ? PluginBKernel::class : null, $this->servingPlugin());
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
        $this->runAsPluginA('/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertTrue($types[0]['main']);
    }

    #[Test]
    public function aSymlinkedPluginDirectoryStillServes(): void
    {
        $real = $this->script->root . '/real/plugina';
        mkdir($real, 0o777, true);
        $link = $this->script->root . '/local/plugina';
        symlink($real, $link);
        $this->script->plugin('plugina', $link);
        $this->script->run($real . '/index.php');
        $this->globalsFor('/local/plugina/index.php', '/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertTrue($types[0]['main']);
    }

    #[Test]
    public function aModulePluginEntryIsServedByItsPlugin(): void
    {
        $this->script->plugin('plugina');
        $module = $this->script->plugin('plugina_module');
        $this->script->run($module . '/index.php');
        $this->globalsFor('/local/plugina_module/index.php', '/hello');
        $typesA = $this->recordRequestTypes(PluginAKernel::class);
        $typesB = $this->recordRequestTypes(PluginBKernel::class);

        PluginBKernel::handleReturning('/local/plugina_module/index.php');
        PluginAKernel::handleReturning('/local/plugina_module/index.php');

        self::assertFalse($typesB[0]['main']);
        self::assertTrue($typesA[0]['main']);
    }

    #[Test]
    public function aRequestOfNoPluginHasNoMainRequest(): void
    {
        $this->script->plugin('plugina');
        $this->script->run($this->script->root . '/public/index.php');
        $this->globalsFor('/index.php', '/hello');
        $types = $this->recordRequestTypes(PluginAKernel::class);

        PluginAKernel::handleReturning('/index.php');
        PluginAKernel::handleRequest(Request::create('/hello'));

        self::assertSame([false, false], array_column($types->getArrayCopy(), 'main'));
        self::assertNull($this->servingPlugin());
    }

    #[Test]
    public function aSubRequestThatEmbedsATokenIsMarkedPrivate(): void
    {
        $this->script->plugin('plugina');
        $this->script->plugin('pluginb');
        $this->script->run($this->script->router());
        $this->globalsFor('/r.php', '/local_pluginb/hello');

        // Plugin B serves; plugin A answers inside it, as a sub-request, which
        // the framework's main-request cache listener never sees.
        $GLOBALS['__middag_test_dispatched_route'] = [\local_pluginb\route\ProxyRoute::class, 'proxy'];
        $this->proxy(PluginBKernel::class, 'hello');
        self::assertSame(PluginBKernel::class, $this->servingPlugin());

        // The plain call first: the session's usage counts for the process.
        $plain = PluginAKernel::handleRequest(Request::create('/hello'));
        $token = PluginAKernel::handleRequest(Request::create('/token'));
        $session = PluginAKernel::handleRequest(Request::create('/session'));

        foreach (['token' => $token, 'session' => $session] as $case => $response) {
            self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'), $case);
            self::assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'), $case);
            self::assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'), $case);
        }

        self::assertStringNotContainsString('must-revalidate', (string) $plain->headers->get('Cache-Control'), 'A sub-request that used no session and took no token stays as it is.');
    }

    #[Test]
    public function aNoPluginResponseThatUsedTheSessionIsPrivate(): void
    {
        $this->script->run($this->script->root . '/public/index.php');

        $response = PluginAKernel::handleRequest(Request::create('/session'));

        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'));
    }

    #[Test]
    public function aNoPluginResponseThatTookAVerifierTokenIsPrivate(): void
    {
        $this->script->run($this->script->root . '/public/index.php');

        $response = PluginAKernel::handleRequest(Request::create('/token'));

        self::assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('max-age=0', (string) $response->headers->get('Cache-Control'));

        $plain = PluginAKernel::handleRequest(Request::create('/hello'));

        self::assertStringNotContainsString('must-revalidate', (string) $plain->headers->get('Cache-Control'), 'A response that used no session and took no token stays as it is.');
    }

    #[Test]
    public function aSubRequestStillHasItsSession(): void
    {
        $this->runAsPluginA('/hello');
        PluginAKernel::handleReturning('/local/plugina/index.php');

        $response = PluginBKernel::handleRequest(Request::create('/echo'));
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($echo['session']);
        self::assertNotContains('_middag_csrf_token', $echo['attributes']);

        $session = PluginBKernel::get('middag.session');
        self::assertInstanceOf(Session::class, $session);
        self::assertSame([], $session->getFlashBag()->peekAll());
    }

    #[Test]
    public function aNestedHandleOfTheServingPluginIsASubRequest(): void
    {
        $this->runAsPluginA('/nested');
        $types = $this->recordRequestTypes(PluginAKernel::class);
        EntryController::$inside = static function (Request $request): Response {
            PluginAKernel::handleRequest(Request::create('/hello'));
            $_SERVER['REQUEST_URI'] = '/local/plugina/index.php/hello';
            $_SERVER['PHP_SELF'] = '/local/plugina/index.php/hello';

            return PluginAKernel::handleReturning('/local/plugina/index.php');
        };

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertSame([true, false, false], array_column($types->getArrayCopy(), 'main'));
        self::assertSame(['/nested', '/hello', '/hello'], array_column($types->getArrayCopy(), 'path'));
    }

    #[Test]
    public function anEmittingHandleOutsideTheEntryThrows(): void
    {
        $this->runAsPluginA('/nested');

        try {
            PluginBKernel::handle('/local/plugina/index.php');
            self::fail('A plugin that does not serve cannot emit.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('handle()', $logicException->getMessage());
        }

        $caught = null;
        EntryController::$inside = static function () use (&$caught): Response {
            try {
                PluginAKernel::handle('/local/plugina/index.php');
            } catch (LogicException $logicException) {
                $caught = $logicException;
            }

            return new Response('inside');
        };

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertInstanceOf(LogicException::class, $caught, 'Inside the entry a second handle() throws.');
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function proxy(string $kernel, string $path): ResponseInterface
    {
        $psr17 = new Psr17Factory();
        $request = $psr17->createServerRequest('GET', 'https://moodle.example/r.php/local_plugina/' . $path, [
            'SCRIPT_NAME' => '/r.php',
            'SCRIPT_FILENAME' => $this->script->router(),
        ]);

        return RouterBridgeSupport::proxyRequest($kernel, $request, $psr17->createResponse(), $path);
    }

    private function servingPlugin(): ?string
    {
        $slot = new ReflectionProperty(Kernel::class, 'servingPlugin');

        $value = $slot->getValue();

        return \is_string($value) ? $value : null;
    }
}
