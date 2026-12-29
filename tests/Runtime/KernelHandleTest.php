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

use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingEmitter;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * `handle()` emits the response through the host emitter, then terminates,
 * and never ends the process: the plugin entry returns and Moodle's shutdown
 * manager runs.
 *
 * @internal
 */
#[CoversClass(KernelBootException::class)]
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelHandleTest extends EntryTestCase
{
    #[Test]
    public function handleEmitsThenTerminates(): void
    {
        $this->useRecordingEmitter();
        $this->runAsPluginA('/hello');
        $this->recordTerminate();

        PluginAKernel::handle('/local/plugina/index.php');

        self::assertSame(['emit', 'terminate'], EntryController::$seen);
    }

    #[Test]
    public function handleNeverEndsTheProcess(): void
    {
        $this->runAsPluginA('/hello');

        ob_start();
        PluginAKernel::handle('/local/plugina/index.php');
        self::assertSame('hello', ob_get_clean());

        // The call returned: handle() ended nothing, and it registered no
        // exit of its own in the files that emit.
        self::assertSame(200, $this->headers->status);

        foreach ([Kernel::class, MoodleResponseEmitter::class] as $class) {
            $file = (new ReflectionClass($class))->getFileName();
            self::assertIsString($file);

            foreach (PhpToken::tokenize((string) file_get_contents($file)) as $token) {
                self::assertFalse($token->is(T_EXIT), $class . ' calls exit or die');
            }
        }
    }

    #[Test]
    #[TestWith(['text/html', '<h1>Service Unavailable</h1>'])]
    #[TestWith(['application/json', '{"success":false,"error":"server_error","message":"Service Unavailable"}'])]
    public function aPluginThatDoesNotStartAnswers503AndSaysNothingOfTheCause(string $accept, string $expected): void
    {
        FixtureComposition::$builders[PluginAKernel::class] = static fn (): never => throw new RuntimeException('the password of the service is wrong');
        $this->runAsPluginA('/hello');
        $_SERVER['HTTP_ACCEPT'] = $accept;

        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        ini_set('error_log', $log);

        ob_start();
        PluginAKernel::handle('/local/plugina/index.php');
        $page = (string) ob_get_clean();
        $again = PluginAKernel::handleRequest($this->get('/hello'));

        self::assertSame(503, $this->headers->status);
        self::assertStringContainsString($expected, $page);
        self::assertStringNotContainsString('password', $page);
        self::assertSame(503, $again->getStatusCode());
        self::assertSame('300', $again->headers->get('Retry-After'));
        self::assertSame(1, substr_count((string) file_get_contents($log), '[middag.critical]'), 'The log says it once, with the cause.');
        self::assertStringContainsString('of the service is wrong', (string) file_get_contents($log));
        unlink($log);
    }

    #[Test]
    public function whileMoodleIsUpdatedThePluginDoesNotStartAndStartsAfterIt(): void
    {
        global $CFG;
        PluginAKernel::init();
        $CFG->upgraderunning = time() + 300;
        $CFG->libdir ??= '';

        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        ini_set('error_log', $log);

        try {
            self::assertSame(503, PluginAKernel::handleRequest($this->get('/hello'))->getStatusCode());
            self::assertNull(HostCallback::forInterfaceCallback(static fn (): object => PluginAKernel::container()));
            self::assertSame('', file_get_contents($log), 'It is no failure.');
        } finally {
            unset($CFG->upgraderunning);
            unlink($log);
        }

        self::assertSame(200, PluginAKernel::handleRequest($this->get('/hello'))->getStatusCode());
    }

    private function useRecordingEmitter(): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->register(ResponseEmitterInterface::class, RecordingEmitter::class)
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        RecordingEmitter::$fail = false;
    }

    private function recordTerminate(): void
    {
        $dispatcher = PluginAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::TERMINATE, static function (): void {
            EntryController::$seen[] = 'terminate';
        });
    }
}
