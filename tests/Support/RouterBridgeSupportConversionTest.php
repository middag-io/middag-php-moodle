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

use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Support\Fixture\ProxyController;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The bridge converts the request with `HttpFoundationFactory` and the
 * response with `PsrHttpFactory`, gives the converted request the origin of
 * `$CFG->wwwroot`, never lets a PSR-7 attribute mark it as a web-service-token
 * request, and, on the native path, buffers a streamed response.
 *
 * @internal
 */
#[CoversClass(RouterBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class RouterBridgeSupportConversionTest extends RouterBridgeTestCase
{
    private string $file = '';

    protected function tearDown(): void
    {
        if ($this->file !== '') {
            @unlink($this->file);
        }

        parent::tearDown();
    }

    #[Test]
    public function requestGoesThroughHttpFoundationFactory(): void
    {
        $upload = $this->psr17->createUploadedFile($this->psr17->createStream('file-bytes'), 10, UPLOAD_ERR_OK, 'notes.txt', 'text/plain');
        $request = $this->slimRequest('POST', 'echo?x=1')->withUploadedFiles(['doc' => $upload]);

        $echo = $this->echo($this->proxy($request, 'echo'));

        // The factory turns a PSR-7 upload into a Symfony upload.
        self::assertSame(['doc' => \Symfony\Bridge\PsrHttpMessage\Factory\UploadedFile::class], $echo['file_class']);
        self::assertSame(UploadedFile::class, get_parent_class($echo['file_class']['doc']));
        self::assertSame(['doc' => 'file-bytes'], $echo['file_contents']);

        $code = $this->code();
        self::assertStringContainsString('HttpFoundationFactory())->createRequest(', $code);
        self::assertStringNotContainsString('new Request(', $code);
        self::assertStringNotContainsString('Request::create', $code);
    }

    #[Test]
    public function responseGoesThroughPsrHttpFactory(): void
    {
        $response = $this->proxy($this->slimRequest('GET', 'multi'), 'multi');

        // The factory collects the cookies under one Set-Cookie list and takes the reason phrase from the status table.
        self::assertCount(2, $response->getHeader('Set-Cookie'));
        self::assertSame('OK', $response->getReasonPhrase());
        self::assertSame('multi', (string) $response->getBody());

        $code = $this->code();
        self::assertStringContainsString('PsrHttpFactory(', $code);
        self::assertStringContainsString('->createResponse(', $code);
    }

    #[Test]
    public function theConvertedRequestHasTheWwwrootOrigin(): void
    {
        $request = $this->psr17->createServerRequest('GET', 'https://forged.example:9999/r.php/local_plugina/echo', [
            'SCRIPT_NAME' => '/r.php',
            'SERVER_NAME' => 'forged.example',
            'SERVER_PORT' => 9999,
            'HTTP_HOST' => 'forged.example:9999',
        ])->withHeader('Host', 'forged.example:9999')
            ->withHeader('X-Forwarded-Host', 'edge.example');

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame('https://moodle.example', $echo['origin']);
        self::assertSame('moodle.example', $echo['host']);
        self::assertTrue($echo['secure']);
        self::assertSame(['moodle.example'], $echo['headers']['host']);
    }

    #[Test]
    public function theWwwrootPortIsKept(): void
    {
        global $CFG;
        $CFG->wwwroot = 'https://moodle.example:8443';

        $echo = $this->echo($this->proxy($this->slimRequest('GET', 'echo'), 'echo'));

        self::assertSame('https://moodle.example:8443', $echo['origin']);
    }

    #[Test]
    public function aPsr7AttributeNeverMarksTheRequestStateless(): void
    {
        $request = $this->slimRequest('GET', 'echo')
            ->withAttribute('_middag_stateless', true)
            ->withAttribute('_stateless', true)
            ->withAttribute('_middag_webservice_token', 'abc')
            ->withAttribute('_controller', 'forged')
            ->withAttribute('route_name', 'native.echo');

        $response = $this->proxy($request, 'echo');
        $echo = $this->echo($response);

        self::assertSame('native.echo', $echo['attribute'], 'An ordinary attribute is forwarded.');

        foreach (['_middag_stateless', '_stateless', '_middag_webservice_token'] as $reserved) {
            self::assertNotContains($reserved, $echo['attributes'], $reserved);
        }

        // The router matched the route itself: a forged `_controller` would have skipped it.
        self::assertSame('/api/echo', $echo['path']);
    }

    #[Test]
    public function theForwardedRequestSaysItCameThroughTheNativeRouter(): void
    {
        $echo = $this->echo($this->proxy($this->slimRequest('GET', 'echo'), 'echo'));

        self::assertContains(RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE, $echo['attributes']);
        self::assertTrue($echo['native_router']);
    }

    #[Test]
    public function theNativeRouterMarkIsTheBridgesOwnNotTheCallers(): void
    {
        $request = $this->slimRequest('GET', 'echo')
            ->withAttribute(RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE, 'forged');

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertTrue($echo['native_router'], 'The bridge sets the mark itself; a caller cannot choose its value.');
    }

    #[Test]
    public function streamedResponseIsBufferedOnTheNativePath(): void
    {
        $response = $this->proxy($this->slimRequest('GET', 'p-stream'), 'p-stream');

        self::assertSame(200, $response->getStatusCode());
        $body = $response->getBody();
        self::assertSame('alphabetagamma', (string) $body);
        self::assertTrue($body->isSeekable());
        self::assertSame('php://temp', $body->getMetadata('uri'), 'The stream was collected into a memory buffer.');
        self::assertSame(14, $body->getSize());
    }

    #[Test]
    public function aRangedFileResponseIsBufferedToo(): void
    {
        $this->useFile('abcdefghij');

        $response = $this->proxy($this->slimRequest('GET', 'p-file')->withHeader('Range', 'bytes=2-5'), 'p-file');

        self::assertSame(206, $response->getStatusCode());
        self::assertSame('php://temp', $response->getBody()->getMetadata('uri'));
        self::assertSame('cdef', (string) $response->getBody());
        self::assertSame(['bytes 2-5/10'], $response->getHeader('Content-Range'));
    }

    #[Test]
    public function fileResponseWithoutRangeIsAFileStream(): void
    {
        $this->useFile('abcdefghij');

        $response = $this->proxy($this->slimRequest('GET', 'p-file'), 'p-file');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->file, $response->getBody()->getMetadata('uri'), 'The body is the file stream itself.');
        self::assertSame('abcdefghij', (string) $response->getBody());
    }

    private function useFile(string $contents): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'mfmfile');
        file_put_contents($this->file, $contents);
        ProxyController::$file = $this->file;
    }

    private function code(): string
    {
        $file = (new ReflectionClass(RouterBridgeSupport::class))->getFileName();
        self::assertIsString($file);
        $code = '';

        foreach (PhpToken::tokenize((string) file_get_contents($file)) as $token) {
            if (!$token->is([T_COMMENT, T_DOC_COMMENT])) {
                $code .= $token->text;
            }
        }

        return $code;
    }
}
