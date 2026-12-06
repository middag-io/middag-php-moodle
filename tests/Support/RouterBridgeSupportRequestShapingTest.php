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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * The bridge shapes Moodle's PSR-7 request into the request the kernel
 * matches: the path becomes `/api/<path>` from the raw URI, the entry-script
 * server parameters are emptied so the framework derives no base path from
 * `r.php`, and the query is rebuilt from the URI. It also undoes what Moodle's
 * request validation does before the route runs: a url-encoded body is parsed
 * again, a multipart POST falls back to `$_POST` and `$_FILES`, and the raw
 * path is forwarded and decoded once.
 *
 * @internal
 */
#[CoversClass(RouterBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class RouterBridgeSupportRequestShapingTest extends RouterBridgeTestCase
{
    #[Test]
    #[DataProvider('scriptNameProvider')]
    public function thePathBecomesApiPathFromTheRawUri(string $scriptName): void
    {
        $request = $this->psr17->createServerRequest(
            'GET',
            'https://moodle.example' . $scriptName . '/local_producta/echo',
            [
                'SCRIPT_NAME' => $scriptName,
                'SCRIPT_FILENAME' => '/var/www/html' . $scriptName,
                'PHP_SELF' => $scriptName . '/local_producta/echo',
                'REQUEST_URI' => $scriptName . '/local_producta/echo',
            ],
        );

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame('/api/echo', $echo['path']);
    }

    /**
     * A Moodle install served from a sub-directory (even one named like the API
     * prefix) must not shift the path the framework router matches.
     *
     * @return iterable<string, array{string}>
     */
    public static function scriptNameProvider(): iterable
    {
        yield 'root install' => ['/r.php'];

        yield 'sub-directory install' => ['/moodle/r.php'];

        yield 'sub-directory named api' => ['/api/r.php'];
    }

    #[Test]
    public function theEntryScriptParametersAreEmptied(): void
    {
        $request = $this->slimRequest('GET', 'echo');

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame('', $echo['script_name']);
        self::assertSame('', $echo['script_filename']);
        self::assertSame('/api/echo', $echo['php_self']);
        self::assertSame('', $echo['base'], 'The framework derives no base path from r.php.');
    }

    #[Test]
    public function theQueryIsRebuiltFromTheUri(): void
    {
        // Moodle's request validator drops every query param the route does not
        // declare, so the route handler receives empty query params while the
        // URI still carries the full query string.
        $request = $this->slimRequest('GET', 'echo?type=course&sesskey=abc&wstoken=t0k&tags%5B%5D=a&tags%5B%5D=b')
            ->withQueryParams([]);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(
            ['type' => 'course', 'sesskey' => 'abc', 'wstoken' => 't0k', 'tags' => ['a', 'b']],
            $echo['query'],
        );
        self::assertSame('type=course&sesskey=abc&wstoken=t0k&tags%5B%5D=a&tags%5B%5D=b', $echo['query_string']);
    }

    /**
     * Moodle's request validator empties the parsed body of a route that
     * declares no body; the raw form stream is still there.
     */
    #[Test]
    #[DataProvider('formMethodProvider')]
    public function aUrlEncodedBodyIsParsedAgain(string $method): void
    {
        $request = $this->slimRequest($method, 'echo')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8')
            ->withBody($this->readStream('sesskey=abc&name=Ada+L&tags%5B%5D=x'))
            ->withParsedBody([]);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['sesskey' => 'abc', 'name' => 'Ada L', 'tags' => ['x']], $echo['form']);
        self::assertSame('sesskey=abc&name=Ada+L&tags%5B%5D=x', $echo['content']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formMethodProvider(): iterable
    {
        yield 'POST' => ['POST'];

        yield 'PUT' => ['PUT'];

        yield 'PATCH' => ['PATCH'];
    }

    #[Test]
    public function aMultipartPostFallsBackToTheGlobals(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mfmup');
        self::assertIsString($tmp);
        file_put_contents($tmp, 'file-bytes');
        $_POST = ['sesskey' => 'abc', 'title' => 'Report'];
        $_FILES = ['doc' => [
            'name' => 'report.txt',
            'type' => 'text/plain',
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => 10,
        ]];

        $request = $this->slimRequest('POST', 'echo')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=x')
            ->withParsedBody([]);

        try {
            $echo = $this->echo($this->proxy($request, 'echo'));
        } finally {
            @unlink($tmp);
        }

        self::assertSame(['sesskey' => 'abc', 'title' => 'Report'], $echo['form']);
        self::assertSame(['doc' => 'report.txt'], $echo['files']);
        self::assertSame(['doc' => 'file-bytes'], $echo['file_contents']);
    }

    #[Test]
    public function anEmptyMultipartBodyStaysEmptyWhenThePhpGlobalsAreEmpty(): void
    {
        $_POST = [];
        $_FILES = [];
        $request = $this->slimRequest('POST', 'echo')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=x')
            ->withParsedBody([]);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame([], $echo['form']);
        self::assertSame([], $echo['files']);
    }

    #[Test]
    public function aParsedBodyMoodleAlreadyProvidedIsKept(): void
    {
        $_POST = ['from' => 'globals'];
        $request = $this->slimRequest('POST', 'echo')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=x')
            ->withParsedBody(['from' => 'request']);

        $echo = $this->echo($this->proxy($request, 'echo'));

        self::assertSame(['from' => 'request'], $echo['form']);
    }

    #[Test]
    #[DataProvider('encodedPathProvider')]
    public function theRawPathIsDecodedOnce(string $rawTail, string $slimPath, string $expectedId): void
    {
        $response = $this->proxy($this->slimRequest('GET', $rawTail), $slimPath);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($expectedId, (string) $response->getBody());
    }

    /**
     * Moodle's router hands the proxy a path Slim already decoded once; the
     * framework router must decode the raw URI path exactly once, as on the
     * plugin's native endpoint.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function encodedPathProvider(): iterable
    {
        // raw URI tail, path as Slim decodes it, id the controller must see
        yield 'encoded slash' => ['item/a%2Fb', 'item/a/b', 'a/b'];

        yield 'encoded percent before 2F' => ['item/a%252Fb', 'item/a%2Fb', 'a%2Fb'];

        yield 'double-encoded percent' => ['item/segments%25252Ffields', 'item/segments%252Ffields', 'segments%252Ffields'];

        yield 'encoded percent before 41' => ['item/a%2541', 'item/a%41', 'a%41'];

        yield 'encoded letter' => ['item/a%41', 'item/aA', 'aA'];
    }

    #[Test]
    #[DataProvider('doublyDecodedPathProvider')]
    public function theRawPathIsDecodedOnceWhenSlimDecodedItTwice(string $rawTail, string $expectedId): void
    {
        $slimPath = rawurldecode(rawurldecode($rawTail));

        $response = $this->proxy($this->slimRequest('GET', $rawTail), $slimPath);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame($expectedId, (string) $response->getBody());
    }

    /**
     * Moodle 5.3's Slim decodes the matched path twice (once while resolving
     * the route, once for the route arguments). The framework router must
     * still decode the raw URI path exactly once.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function doublyDecodedPathProvider(): iterable
    {
        // raw URI tail, id the controller must see (native endpoint result)
        yield 'encoded percent before 73' => ['item/segments/field%2573', 'segments/field%73'];

        yield 'encoded percent before 2F' => ['item/segments%252Ffields', 'segments%2Ffields'];

        yield 'encoded slash inside a parameter' => ['item/segments/fields/a%252Fb/options', 'segments/fields/a%2Fb/options'];

        yield 'encoded slash' => ['item/a%2Fb', 'a/b'];

        yield 'encoded letter' => ['item/a%41', 'aA'];
    }

    #[Test]
    public function thePathIsEncodedWhenTheUriDoesNotCarryIt(): void
    {
        $request = $this->psr17->createServerRequest('GET', 'https://moodle.example/r.php/elsewhere');

        $response = $this->proxy($request, 'item/a%41 b');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('a%41 b', (string) $response->getBody());
    }
}
