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

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Architecture\SourceFiles;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The entry points speak HttpFoundation: `handleReturning()` returns a
 * `Response`, `handleRequest()` takes a `Request` and reads no global, and no
 * PSR-7 type appears in either signature.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelEntrySignaturesTest extends EntryTestCase
{
    use SourceFiles;

    #[Test]
    public function handleReturningReturnsAnHttpFoundationResponse(): void
    {
        $this->runAsProductA('/hello');

        self::assertSame(Response::class, $this->returnType('handleReturning'));

        $response = ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertInstanceOf(Response::class, $response);
        self::assertSame('hello', $response->getContent());
    }

    #[Test]
    public function handleRequestTakesAnHttpFoundationRequest(): void
    {
        $parameters = (new ReflectionMethod(Kernel::class, 'handleRequest'))->getParameters();

        self::assertCount(1, $parameters);
        self::assertSame(Request::class, $parameters[0]->getType()?->__toString());

        $response = ProductAKernel::handleRequest($this->get('/hello'));

        self::assertSame('hello', $response->getContent());
    }

    #[Test]
    public function noPsr7TypeAppearsInTheEntrySignatures(): void
    {
        foreach (['handle', 'handleReturning', 'handleRequest', 'request'] as $name) {
            $method = new ReflectionMethod(Kernel::class, $name);
            $types = [$method->getReturnType(), ...array_map(static fn (ReflectionParameter $parameter): ?ReflectionType => $parameter->getType(), $method->getParameters())];

            foreach ($types as $type) {
                self::assertStringNotContainsString('Psr\Http\Message', (string) $type, $name);
            }
        }

        $code = self::codeOnly((string) file_get_contents((new ReflectionClass(Kernel::class))->getFileName() ?: ''));
        self::assertStringNotContainsString('Psr\Http\Message', $code);
        self::assertStringNotContainsString('ServerRequestInterface', $code);
    }

    #[Test]
    public function handleRequestReadsNoGlobal(): void
    {
        $_GET = ['from' => 'global'];
        $_POST = ['from' => 'global'];
        $_SERVER['REQUEST_URI'] = '/global-uri';
        $_SERVER['REQUEST_METHOD'] = 'DELETE';

        $response = ProductAKernel::handleRequest(Request::create('/echo?from=request', 'PUT'));
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('PUT', $echo['method']);
        self::assertSame('/echo', $echo['path']);
        self::assertSame(['from' => 'request'], $echo['query']);
        self::assertSame([], $echo['form']);

        $source = (string) file_get_contents((new ReflectionClass(Kernel::class))->getFileName() ?: '');
        $start = (int) strpos($source, 'public static function handleRequest');
        $body = substr($source, $start, (int) strpos($source, 'public static function claimNativeRoute') - $start);
        self::assertDoesNotMatchRegularExpression('/\$_(GET|POST|SERVER|COOKIE|FILES)|createFromGlobals|request\(/', $body);
    }

    private function returnType(string $method): string
    {
        $type = (new ReflectionMethod(Kernel::class, $method))->getReturnType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);

        return $type->getName();
    }
}
