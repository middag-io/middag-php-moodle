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

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleLibraryVersionNotice;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Logging\Fixture\ThrowingLogger;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;

/**
 * The error listener of the kernel logs through `FailSafeLogger(RedactingLogger(inner))`,
 * and `inner` is never `MoodleLogger`, which calls `debugging()` and echoes
 * the message into the page before the error response is sent.
 *
 * @internal
 */
#[RunTestsInSeparateProcesses]
final class ErrorListenerLoggerBindingTest extends EntryTestCase
{
    #[Test]
    public function theErrorListenerNeverGetsMoodleLogger(): void
    {
        // The plugin keeps the library's own binding: LoggerInterface is MoodleLogger.
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, MoodleLogger::class);
        });

        $this->expectOutputString('');
        $logged = ErrorLogCapture::during(fn (): mixed => PluginAKernel::handleRequest($this->failing()));

        self::assertStringContainsString('[middag.critical]', $logged, 'the one line of the failure reaches the error log');
        self::assertStringContainsString('secret-detail-9c1d', $logged);
        self::assertArrayNotHasKey('__middag_test_debugging', $GLOBALS, 'MoodleLogger would have called debugging()');
    }

    #[Test]
    public function aLoggerThePluginBoundItselfStaysTheInnerLogger(): void
    {
        // RecordingLogger is what EntryComposition binds by default.
        $response = PluginAKernel::handleRequest($this->failing());

        self::assertSame(500, $response->getStatusCode());
        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('critical', RecordingLogger::$records[0]['level']);
    }

    #[Test]
    public function aLoggerOfThePluginThatFailsDoesNotStopWhoWrites(): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class);
            $builder->setAlias('test.logger', LoggerInterface::class)->setPublic(true);
        });
        $logger = PluginAKernel::container()->get('test.logger');
        self::assertInstanceOf(LoggerInterface::class, $logger);

        $logged = ErrorLogCapture::during(static fn () => $logger->warning('order_failed'));

        self::assertStringContainsString('A line of level "warning" was not written', $logged);
    }

    #[Test]
    public function aPluginThatGivesItsLoggerToTheReadyContainerStarts(): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        });
        $build = FixtureComposition::$builders[PluginAKernel::class];
        FixtureComposition::$builders[PluginAKernel::class] = static function (RouterInterface $router) use ($build): ContainerInterface {
            $container = $build($router);
            self::assertInstanceOf(ContainerBuilder::class, $container);
            $container->set(LoggerInterface::class, new ThrowingLogger());

            return $container;
        };
        $logger = PluginAKernel::get(LoggerInterface::class);

        $logged = ErrorLogCapture::during(function () use ($logger): void {
            $logger->warning('order_failed');
            self::assertSame(500, PluginAKernel::handleRequest($this->failing())->getStatusCode());
        });

        self::assertStringContainsString('A line of level "warning" was not written', $logged);
        self::assertStringContainsString('A line of level "critical" was not written', $logged);
    }

    #[Test]
    public function aFailingLoggerNeverChangesTheResponse(): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LoggerInterface::class, ThrowingLogger::class);
        });

        $response = null;
        $logged = ErrorLogCapture::during(function () use (&$response): void {
            $response = PluginAKernel::handleRequest($this->failing());
        });

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('server_error', json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)['error']);
        self::assertStringContainsString('A line of level "critical" was not written', $logged);
    }

    #[Test]
    public function aFailedBootIsLoggedThroughErrorLogLogger(): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static fn (): never => throw new RuntimeException('broken plugin');

        $this->expectOutputString('');
        $logged = ErrorLogCapture::during(static function (): void {
            HostCallback::forInterfaceCallback(static fn () => PluginAKernel::get(FixtureGreeter::class)->greet(), false);
        });

        self::assertStringContainsString('[middag.critical] The kernel of', $logged);
        self::assertStringContainsString(PluginAKernel::class, $logged);
        self::assertArrayNotHasKey('__middag_test_debugging', $GLOBALS);
    }

    #[Test]
    public function theVersionNoticeUsesTheContainerLogger(): void
    {
        // MoodleBootstrap binds the notice to the kernel's error logger.
        $configured = new ContainerBuilder();
        $configured->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->configure($configured);
        self::assertSame(HttpKernelFactory::ERROR_LOGGER_ID, (string) $configured->getDefinition(LibraryVersionNoticeInterface::class)->getArgument(1));

        // The same binding over the fixture plugin, whose store fails: the line reaches the container logger.
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(LibraryVersionNoticeInterface::class, MoodleLibraryVersionNotice::class)
                ->setArguments(['local_plugina', new Reference(HttpKernelFactory::ERROR_LOGGER_ID)]);
        });
        $GLOBALS['__middag_test_cache_make_throws'] = true;

        try {
            PluginAKernel::init();
        } finally {
            unset($GLOBALS['__middag_test_cache_make_throws']);
        }

        $messages = array_column(RecordingLogger::$records, 'message');
        self::assertContains('The library version results of {component} cannot be stored: {message}', $messages);
        self::assertArrayNotHasKey('__middag_test_debugging', $GLOBALS, 'MoodleLogger would have called debugging()');
    }

    private function failing(): Request
    {
        $request = Request::create('/fail');
        $request->headers->set('Accept', 'application/json');

        return $request;
    }
}
