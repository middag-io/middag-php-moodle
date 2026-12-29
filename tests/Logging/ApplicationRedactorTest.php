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
use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Logging\Redactor\DefaultSecretRedactor;
use Middag\Moodle\Bus\TaskFailure;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\LineWriter;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Logging\OneLine;
use Middag\Moodle\Runtime\Container\MoodleErrorLoggerPass;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Every log of the adapter hides what the application asks to hide, and the
 * line of a failed request says which request it was.
 *
 * @internal
 */
#[CoversClass(OneLine::class)]
#[CoversClass(LineWriter::class)]
#[CoversClass(MoodleLogger::class)]
#[CoversClass(ErrorLogLogger::class)]
#[CoversClass(MoodleErrorLoggerPass::class)]
#[RunTestsInSeparateProcesses]
final class ApplicationRedactorTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            // The binding of the library, in the place of the recorder of the fixture.
            $library = new ContainerBuilder();
            (new MoodleBootstrap('local_plugina', 'local_plugina_failed'))->configure($library);
            $builder->setDefinition(LoggerInterface::class, $library->getDefinition(LoggerInterface::class));
            // The application binds its own after the defaults of the framework.
            $builder->register(SecretRedactorInterface::class, DefaultSecretRedactor::class)->setArguments([['documento']]);
            $builder->setParameter(LogTrace::VERSION_PARAMETER, '2026122800');
            $builder->setParameter(LogTrace::ENVIRONMENT_PARAMETER, 'staging');
        });
    }

    #[Test]
    #[TestWith(['the main log, a field'])]
    #[TestWith(['the main log, an exception'])]
    #[TestWith(['the log of a failure, a field'])]
    #[TestWith(['the log of a failure, an exception'])]
    #[TestWith(['a failed task'])]
    public function whatTheApplicationHidesIsHidden(string $where): void
    {
        PluginAKernel::init();
        $failure = new RuntimeException('the import stopped, documento=12345678909');

        $logged = ErrorLogCapture::during(static fn (): mixed => match ($where) {
            'the main log, a field' => self::mainLog()->error('the import stopped', ['documento' => '12345678909']),
            'the main log, an exception' => self::mainLog()->error('failed', ['exception' => $failure]),
            'the log of a failure, a field' => PluginAKernel::errorLogger()->error('the import stopped: {documento}', ['documento' => '12345678909']),
            'the log of a failure, an exception' => PluginAKernel::errorLogger()->error('failed', ['exception' => $failure]),
            default => TaskFailure::record(PluginAKernel::errorLogger(), LogLevel::ERROR, 'The task failed.', $failure),
        }) . json_encode($GLOBALS['__middag_test_debugging'] ?? []);

        self::assertStringContainsString('the import stopped', $logged);
        self::assertStringNotContainsString('12345678909', $logged);
    }

    #[Test]
    public function theLineOfAFailedRequestSaysWhichRequestItWas(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 42];
        $this->script->run($this->script->plugin('plugina') . '/index.php');
        $this->globalsFor('/local/plugina/index.php', '/fail');

        $logged = ErrorLogCapture::during(static fn (): mixed => PluginAKernel::handleReturning('/local/plugina/index.php'));

        self::assertSame(1, preg_match('/ \[_trace=(\{.*?\})\]/', $logged, $matches), $logged);
        $trace = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($trace);
        self::assertNotEmpty($trace['requestId']);
        self::assertSame(['2026122800', 'staging', 42], [$trace['version'], $trace['environment'], $trace['actorId']]);
    }

    #[Test]
    public function theErrorLoggerIsTheOneOfTheRequest(): void
    {
        self::assertSame(PluginAKernel::container()->get(HttpKernelFactory::ERROR_LOGGER_ID), PluginAKernel::errorLogger());
    }

    private static function mainLog(): LoggerInterface
    {
        $logger = PluginAKernel::get(LoggerInterface::class);
        self::assertInstanceOf(MoodleLogger::class, $logger);

        return $logger;
    }
}
