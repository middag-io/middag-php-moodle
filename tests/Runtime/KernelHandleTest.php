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
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingEmitter;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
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
