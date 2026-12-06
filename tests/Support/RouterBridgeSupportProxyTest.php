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

use InvalidArgumentException;
use local_productb\route\ProxyRoute;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use Middag\Moodle\Tests\Support\Fixture\WhoController;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Round-trip tests for RouterBridgeSupport::proxyRequest().
 *
 * Each test builds a PSR-7 request the way Moodle's native router (Slim via
 * r.php) hands it over, sends it through the real kernel of a fixture product
 * against a small test route table, and inspects the PSR-7 response the proxy
 * returns. Nothing in the request or response path is mocked.
 *
 * @internal
 */
#[CoversClass(RouterBridgeSupport::class)]
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class RouterBridgeSupportProxyTest extends RouterBridgeTestCase
{
    private string $previousErrorLog = '';

    #[Test]
    public function aNativeRouteReachesTheKernelOfItsProduct(): void
    {
        $response = $this->proxy($this->slimRequest('POST', 'only-post'), 'only-post');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('post-only', (string) $response->getBody());
        self::assertSame([ProductAKernel::class => 1], FixtureComposition::$builds, 'Only the product of the route booted.');
    }

    #[Test]
    public function aSecondProductRouteReachesItsOwnKernel(): void
    {
        foreach ([ProductAKernel::class => ['local_producta', 'a'], ProductBKernel::class => ['local_productb', 'b']] as $kernel => [$component, $name]) {
            EntryComposition::install(
                $kernel,
                $component,
                static function (ContainerBuilder $builder) use ($name): void {
                    $builder->register(WhoController::class, WhoController::class)
                        ->setArguments([$name])
                        ->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
                },
                routes: ['who' => ['/api/who', [WhoController::class, 'who']]],
                entryRoutes: false,
            );
        }

        $this->script->plugin('productb');

        $first = RouterBridgeSupport::proxyRequest(ProductAKernel::class, $this->slimRequest('GET', 'who'), $this->psr17->createResponse(), 'who');

        // Product A serves the request; while it does, a route of product B is reached.
        $GLOBALS['__middag_test_dispatched_route'] = [ProxyRoute::class, 'proxy'];
        $second = RouterBridgeSupport::proxyRequest(ProductBKernel::class, $this->slimRequest('GET', 'who'), $this->psr17->createResponse(), 'who');

        self::assertSame('a', (string) $first->getBody());
        self::assertSame('b', (string) $second->getBody());
        self::assertSame([ProductAKernel::class => 1, ProductBKernel::class => 1], FixtureComposition::$builds);
    }

    #[Test]
    #[DataProvider('methodProvider')]
    public function forwardsTheHttpMethod(string $method): void
    {
        $echo = $this->echo($this->proxy($this->slimRequest($method, 'echo'), 'echo'));

        self::assertSame($method, $echo['method']);
        self::assertSame('/api/echo', $echo['path']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function methodProvider(): iterable
    {
        yield 'GET' => ['GET'];

        yield 'POST' => ['POST'];

        yield 'PUT' => ['PUT'];

        yield 'DELETE' => ['DELETE'];
    }

    #[Test]
    public function routesMethodRestrictedRoutes(): void
    {
        $allowed = $this->proxy($this->slimRequest('POST', 'only-post'), 'only-post');
        $denied = $this->proxy($this->slimRequest('GET', 'only-post'), 'only-post');

        self::assertSame(200, $allowed->getStatusCode());
        self::assertSame('post-only', (string) $allowed->getBody());
        self::assertSame(405, $denied->getStatusCode());
    }

    #[Test]
    public function keepsTheQueryString(): void
    {
        $request = $this->slimRequest('GET', 'echo?page=2&tags%5B%5D=a&tags%5B%5D=b')
            ->withQueryParams(['page' => '2', 'tags' => ['a', 'b']]);

        $echo = $this->echo($this->proxy($request, '/echo'));

        self::assertSame(['page' => '2', 'tags' => ['a', 'b']], $echo['query']);
        self::assertSame('page=2&tags%5B%5D=a&tags%5B%5D=b', $echo['query_string']);
        self::assertSame('/api/echo', $echo['path']);
    }

    #[Test]
    public function forwardsTheRawJsonBody(): void
    {
        $json = '{"name":"Ada","tags":["x","y"]}';
        $request = $this->slimRequest('POST', 'echo')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->psr17->createStream($json));

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame($json, $echo['content']);
        self::assertSame(['name' => 'Ada', 'tags' => ['x', 'y']], $echo['json']);
    }

    #[Test]
    public function forwardsTheParsedFormBody(): void
    {
        $request = $this->slimRequest('POST', 'echo')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->psr17->createStream('title=Hello&count=3'))
            ->withParsedBody(['title' => 'Hello', 'count' => '3']);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['title' => 'Hello', 'count' => '3'], $echo['form']);
        self::assertSame('title=Hello&count=3', $echo['content']);
    }

    #[Test]
    public function forwardsHeadersIncludingMultipleValues(): void
    {
        $request = $this->slimRequest('GET', 'echo')
            ->withHeader('Authorization', 'Bearer abc')
            ->withHeader('X-Multi', ['first', 'second']);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['Bearer abc'], $echo['headers']['authorization']);
        self::assertSame(['first', 'second'], $echo['headers']['x-multi']);
        self::assertSame(['moodle.example'], $echo['headers']['host'], 'The host is that of wwwroot.');
    }

    #[Test]
    public function forwardsCookiesAttributesAndServerParams(): void
    {
        $request = $this->slimRequest('GET', 'echo')
            ->withCookieParams(['MoodleSession' => 'sess-1', 'theme' => 'dark'])
            ->withAttribute('route_name', 'native.echo');

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['MoodleSession' => 'sess-1', 'theme' => 'dark'], $echo['cookies']);
        self::assertSame('native.echo', $echo['attribute']);
        self::assertSame('203.0.113.9', $echo['client_ip']);
    }

    #[Test]
    public function forwardsUploadedFiles(): void
    {
        $upload = $this->psr17->createUploadedFile(
            $this->psr17->createStream('file-bytes'),
            10,
            UPLOAD_ERR_OK,
            'notes.txt',
            'text/plain',
        );
        $request = $this->slimRequest('POST', 'echo')->withUploadedFiles(['doc' => $upload]);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['doc' => 'notes.txt'], $echo['files']);
    }

    #[Test]
    #[DataProvider('statusProvider')]
    public function statusReasonAndBodyAreCopied(int $code, string $reason): void
    {
        $response = $this->proxy($this->slimRequest('GET', 'status/' . $code), 'status/' . $code);

        self::assertSame($code, $response->getStatusCode());
        self::assertSame($reason, $response->getReasonPhrase());

        $bytes = $this->proxy($this->slimRequest('GET', 'bytes'), 'bytes');

        self::assertSame("\x00\x01\xFF\xFEbinary\r\n\x00tail", (string) $bytes->getBody());
        self::assertSame('application/octet-stream', $bytes->getHeaderLine('Content-Type'));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function statusProvider(): iterable
    {
        yield '201 Created' => [201, 'Created'];

        yield '204 No Content' => [204, 'No Content'];

        yield '422 Unprocessable' => [422, 'Unprocessable Content'];

        yield '503 Unavailable' => [503, 'Service Unavailable'];
    }

    #[Test]
    public function everyValueOfEveryHeaderIsCopied(): void
    {
        $response = $this->proxy($this->slimRequest('GET', 'multi'), 'multi');

        self::assertSame(['one', 'two', 'three'], $response->getHeader('X-Multi'));

        $cookies = $response->getHeader('Set-Cookie');
        self::assertCount(2, $cookies);
        self::assertStringStartsWith('a=1', $cookies[0]);
        self::assertStringStartsWith('b=2', $cookies[1]);
    }

    #[Test]
    public function aKernelHeaderReplacesTheHostHeaderAndOthersStay(): void
    {
        $hostResponse = $this->psr17->createResponse()
            ->withHeader('X-Multi', 'stale')
            ->withHeader('X-Host-Only', 'kept');

        $response = RouterBridgeSupport::proxyRequest(ProductAKernel::class, $this->slimRequest('GET', 'multi'), $hostResponse, 'multi');

        self::assertSame(['one', 'two', 'three'], $response->getHeader('X-Multi'));
        self::assertSame(['kept'], $response->getHeader('X-Host-Only'));
    }

    #[Test]
    public function returnsTheKernel404ForAnUnknownRoute(): void
    {
        $request = $this->slimRequest('GET', 'missing')->withHeader('Accept', 'application/json');

        $response = $this->proxy($request, 'missing');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('"error":"not_found"', (string) $response->getBody());
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('acceptProvider')]
    public function aFailureInsideTheKernelIsRenderedByTheFrameworkAndRelayed(array $headers): void
    {
        $request = $this->slimRequest('GET', 'fail');

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = $this->proxy($request, 'fail');

        self::assertSame(500, $response->getStatusCode());
        $this->assertNoLeak($response);

        if (isset($headers['Accept']) && $headers['Accept'] === 'application/json') {
            self::assertSame('server_error', json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)['error']);
        }
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function acceptProvider(): iterable
    {
        yield 'json client' => [['Accept' => 'application/json']];

        yield 'browser client' => [['Accept' => 'text/html']];
    }

    #[Test]
    public function aBridgeFailureUsesTheFrameworkEnvelope(): void
    {
        $request = $this->slimRequest('POST', 'echo')->withBody($this->explodingStream());

        $log = $this->captureErrorLog();
        $response = $this->proxy($request, 'echo');
        $logged = $this->releaseErrorLog($log);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('{"success":false,"error":"server_error","message":"Internal Server Error"}', (string) $response->getBody());
        $this->assertNoLeak($response);

        // The detail goes to the error log, never to the client.
        self::assertStringContainsString(self::LEAK_MARKER, $logged);
    }

    #[Test]
    public function aKernelThatFailsToBootBecomesTheSameEnvelope(): void
    {
        FixtureComposition::$builders[ProductAKernel::class] = static function (): never {
            throw new RuntimeException('leak-marker-7f3a: the composition root failed');
        };

        $log = $this->captureErrorLog();
        $response = $this->proxy($this->slimRequest('GET', 'echo'), 'echo');
        $logged = $this->releaseErrorLog($log);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('{"success":false,"error":"server_error","message":"Internal Server Error"}', (string) $response->getBody());
        $this->assertNoLeak($response);
        self::assertStringContainsString(self::LEAK_MARKER, $logged);
    }

    #[Test]
    public function rejectsARequestThatIsNotPsr7(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(ServerRequestInterface::class);

        RouterBridgeSupport::proxyRequest(ProductAKernel::class, new stdClass(), $this->psr17->createResponse(), 'echo');
    }

    #[Test]
    public function rejectsAResponseThatIsNotPsr7(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(ResponseInterface::class);

        RouterBridgeSupport::proxyRequest(ProductAKernel::class, $this->slimRequest('GET', 'echo'), new stdClass(), 'echo');
    }

    #[Test]
    public function rejectsAKernelThatIsNotAProductKernel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(Kernel::class);

        RouterBridgeSupport::proxyRequest(stdClass::class, $this->slimRequest('GET', 'echo'), $this->psr17->createResponse(), 'echo');
    }

    /**
     * Send `error_log()` to a file the test reads.
     */
    private function captureErrorLog(): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mfmlog');
        $this->previousErrorLog = (string) ini_get('error_log');
        ini_set('error_log', $file);

        return $file;
    }

    private function releaseErrorLog(string $file): string
    {
        ini_set('error_log', $this->previousErrorLog);
        $logged = (string) file_get_contents($file);
        @unlink($file);

        return $logged;
    }

    private function assertNoLeak(ResponseInterface $response): void
    {
        self::assertStringNotContainsString(self::LEAK_MARKER, (string) $response->getBody());

        foreach ($response->getHeaders() as $values) {
            self::assertStringNotContainsString(self::LEAK_MARKER, implode(' ', $values));
        }
    }

    /**
     * A request body whose read fails, so the failure happens inside the kernel
     * (while it bridges the request) rather than inside a controller.
     */
    private function explodingStream(): StreamInterface
    {
        return new readonly class(Stream::create('')) implements StreamInterface {
            public function __construct(private StreamInterface $inner) {}

            public function __toString(): string
            {
                throw new RuntimeException('leak-marker-7f3a: body read failed');
            }

            public function close(): void
            {
                $this->inner->close();
            }

            public function detach()
            {
                return $this->inner->detach();
            }

            public function getSize(): ?int
            {
                return $this->inner->getSize();
            }

            public function tell(): int
            {
                return $this->inner->tell();
            }

            public function eof(): bool
            {
                return $this->inner->eof();
            }

            public function isSeekable(): bool
            {
                return $this->inner->isSeekable();
            }

            public function seek(int $offset, int $whence = SEEK_SET): void
            {
                $this->inner->seek($offset, $whence);
            }

            public function rewind(): void
            {
                $this->inner->rewind();
            }

            public function isWritable(): bool
            {
                return false;
            }

            public function write(string $string): int
            {
                throw new RuntimeException('read-only');
            }

            public function isReadable(): bool
            {
                return true;
            }

            public function read(int $length): string
            {
                return $this->__toString();
            }

            public function getContents(): string
            {
                return $this->__toString();
            }

            public function getMetadata(?string $key = null)
            {
                return $this->inner->getMetadata($key);
            }
        };
    }
}
