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

use Middag\Framework\Http\Contract\ExceptionRendererInterface;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Moodle\Http\MoodleExceptionRenderer;
use Middag\Moodle\Tests\Logging\ErrorLogCapture;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionParameter;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpFoundation\Request;

/**
 * A 5xx through the kernel is logged exactly once, by the error listener, and
 * the Moodle renderer writes no log line: it carries only the rendering and the
 * 401, 403 and refusal answers.
 *
 * @internal
 */
#[CoversClass(MoodleExceptionRenderer::class)]
#[RunTestsInSeparateProcesses]
final class MoodleExceptionRendererNoLogTest extends EntryTestCase
{
    #[Test]
    public function aServerErrorThroughTheKernelIsLoggedExactlyOnce(): void
    {
        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->register(ExceptionRendererInterface::class, MoodleExceptionRenderer::class)
                ->setArguments([new Definition(DefaultExceptionRenderer::class)]);
        });
        $request = Request::create('/fail');
        $request->headers->set('Accept', 'application/json');

        $errorLog = ErrorLogCapture::during(static function () use ($request, &$response): void {
            $response = ProductAKernel::handleRequest($request);
        });

        self::assertSame(500, $response->getStatusCode());
        self::assertCount(1, RecordingLogger::$records, 'the error listener writes the one line');
        self::assertSame('', $errorLog, 'the renderer falls back to no error_log line either');
    }

    #[Test]
    public function theRendererTakesNoLoggerAndWritesNoLineForA500(): void
    {
        $parameters = (new ReflectionClass(MoodleExceptionRenderer::class))->getConstructor()?->getParameters() ?? [];
        self::assertSame(['inner'], array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters));

        $renderer = new MoodleExceptionRenderer(new DefaultExceptionRenderer());
        $errorLog = ErrorLogCapture::during(static function () use ($renderer, &$response): void {
            $response = $renderer->render(new RuntimeException('boom'), Request::create('/x'), 500, 'server_error', 'Server Error', true);
        });

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('', $errorLog);
    }
}
