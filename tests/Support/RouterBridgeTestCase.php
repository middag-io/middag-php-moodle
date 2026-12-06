<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use local_producta\route\ProxyRoute;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ServingScript;
use Middag\Moodle\Tests\Support\Fixture\ProxyController;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The setup of the native router bridge tests: a PSR-7 request shaped the way
 * Moodle's router (Slim, `r.php`) hands it over goes through the real
 * `RouterBridgeSupport` and the real kernel of a fixture product, against a
 * small route table served by {@see ProxyController}. Nothing in the request
 * or response path is mocked.
 *
 * @internal
 */
abstract class RouterBridgeTestCase extends KernelTestCase
{
    protected const string LEAK_MARKER = 'leak-marker-7f3a';

    protected ServingScript $script;

    protected Psr17Factory $psr17;

    /** @var array<string, mixed> */
    private array $prevServer = [];

    /** @var array<string, mixed> */
    private array $prevGlobals = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prevServer = $_SERVER;
        $this->prevGlobals = ['get' => $_GET, 'post' => $_POST, 'files' => $_FILES];
        $this->psr17 = new Psr17Factory();
        HeaderRecorder::start();

        // Moodle runs r.php and its router dispatches a route of the product:
        // the first proxy call is the product's host entry.
        require_once __DIR__ . '/../Runtime/Fixture/NativeRoutes.php';
        $this->script = new ServingScript();
        $this->script->plugin('producta');
        $this->script->run($this->script->router());
        $GLOBALS['__middag_test_dispatched_route'] = [ProxyRoute::class, 'proxy'];

        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder): void {
                $builder->register(ProxyController::class, ProxyController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
            },
            routes: [
                'p_echo' => ['/api/echo', [ProxyController::class, 'echo']],
                'p_only_post' => ['/api/only-post', [ProxyController::class, 'onlyPost'], [], ['POST']],
                'p_status' => ['/api/status/{code}', [ProxyController::class, 'status'], ['code' => '\d{3}']],
                'p_multi' => ['/api/multi', [ProxyController::class, 'multi']],
                'p_bytes' => ['/api/bytes', [ProxyController::class, 'bytes']],
                'p_item' => ['/api/item/{id}', [ProxyController::class, 'item'], ['id' => '.+']],
                'p_stream' => ['/api/p-stream', [ProxyController::class, 'stream']],
                'p_file' => ['/api/p-file', [ProxyController::class, 'file']],
                'p_fail' => ['/api/fail', [ProxyController::class, 'fail']],
            ],
            entryRoutes: false,
        );
    }

    protected function tearDown(): void
    {
        HeaderRecorder::stop();
        $this->script->remove();
        unset($GLOBALS['__middag_test_dispatched_route']);
        $_SERVER = $this->prevServer;
        [$_GET, $_POST, $_FILES] = [$this->prevGlobals['get'], $this->prevGlobals['post'], $this->prevGlobals['files']];

        parent::tearDown();
    }

    protected function proxy(ServerRequestInterface $request, string $path): ResponseInterface
    {
        return RouterBridgeSupport::proxyRequest(ProductAKernel::class, $request, $this->psr17->createResponse(), $path);
    }

    /**
     * A request shaped like the one Moodle's native router passes to a route
     * handler: the r.php URL and the server params of the real entry script.
     */
    protected function slimRequest(string $method, string $pathAndQuery): ServerRequestInterface
    {
        return $this->psr17->createServerRequest(
            $method,
            'https://moodle.example/r.php/local_producta/' . $pathAndQuery,
            [
                'SCRIPT_NAME' => '/r.php',
                'SCRIPT_FILENAME' => '/var/www/html/r.php',
                'PHP_SELF' => '/r.php/local_producta/' . $pathAndQuery,
                'REQUEST_URI' => '/r.php/local_producta/' . $pathAndQuery,
                'REMOTE_ADDR' => '203.0.113.9',
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function echo(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * A body stream positioned at its end, as after a read by the host.
     */
    protected function readStream(string $contents): StreamInterface
    {
        $stream = $this->psr17->createStream($contents);
        $stream->getContents();

        return $stream;
    }
}
