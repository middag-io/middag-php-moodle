<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Logging;

use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Tests\Logging\Fixture\ThrowingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * The error listener of the kernel logs through `FailSafeLogger(RedactingLogger(inner))`,
 * and `inner` is never `MoodleLogger`, which calls `debugging()` and echoes
 * the message into the page before the error response is sent.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class ErrorListenerLoggerBindingTest extends EntryTestCase
{
    #[Test]
    public function theErrorListenerNeverGetsMoodleLogger(): void
    {
        // The product keeps the library's own binding: LoggerInterface is MoodleLogger.
        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, MoodleLogger::class);
        });

        $this->expectOutputString('');
        $logged = ErrorLogCapture::during(fn (): mixed => ProductAKernel::handleRequest($this->failing()));

        self::assertStringContainsString('[middag.critical]', $logged, 'the one line of the failure reaches the error log');
        self::assertStringContainsString('secret-detail-9c1d', $logged);
        self::assertArrayNotHasKey('__middag_test_debugging', $GLOBALS, 'MoodleLogger would have called debugging()');
    }

    #[Test]
    public function aLoggerTheProductBoundItselfStaysTheInnerLogger(): void
    {
        // RecordingLogger is what EntryComposition binds by default.
        $response = ProductAKernel::handleRequest($this->failing());

        self::assertSame(500, $response->getStatusCode());
        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function aFailingLoggerNeverChangesTheResponse(): void
    {
        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class);
        });

        $response = ProductAKernel::handleRequest($this->failing());

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('server_error', json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)['error']);
    }

    #[Test]
    public function aFailedBootIsLoggedThroughErrorLogLogger(): void
    {
        FixtureComposition::$builders[ProductAKernel::class] = static fn (): never => throw new RuntimeException('broken product');

        $this->expectOutputString('');
        $logged = ErrorLogCapture::during(static function (): void {
            HostCallback::forInterfaceCallback(static fn () => ProductAKernel::get(FixtureGreeter::class)->greet(), false);
        });

        self::assertStringContainsString('[middag.critical] The kernel of', $logged);
        self::assertStringContainsString(ProductAKernel::class, $logged);
        self::assertArrayNotHasKey('__middag_test_debugging', $GLOBALS);
    }

    private function failing(): Request
    {
        $request = Request::create('/fail');
        $request->headers->set('Accept', 'application/json');

        return $request;
    }
}
