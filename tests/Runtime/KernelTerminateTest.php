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

use core_shutdown_manager;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingEmitter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * `handleReturning()` and `handleRequest()` cannot terminate after emission,
 * so each registers the product's termination with Moodle's shutdown manager,
 * which runs it before it closes the session; `handle()` terminates inline and
 * registers nothing, so `kernel.terminate` is dispatched once per response.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelTerminateTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->register(ResponseEmitterInterface::class, RecordingEmitter::class)
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        });
        RecordingEmitter::$fail = false;
        $this->runAsProductA('/hello');

        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::TERMINATE, static function (): void {
            EntryController::$seen[] = 'terminate';
        });
    }

    #[Test]
    public function returningEntriesTerminateAtShutdown(): void
    {
        ProductAKernel::handleReturning('/local/producta/index.php');
        ProductAKernel::handleRequest(Request::create('/hello'));

        self::assertCount(2, core_shutdown_manager::$functions);
        self::assertSame([], EntryController::$seen, 'Nothing terminates before the shutdown.');

        core_shutdown_manager::run();

        self::assertSame(['terminate', 'terminate'], EntryController::$seen);

        core_shutdown_manager::run();

        self::assertCount(2, EntryController::$seen, 'The shutdown ran each termination once.');
    }

    #[Test]
    public function handleTerminatesInlineOnce(): void
    {
        ProductAKernel::handle('/local/producta/index.php');

        self::assertSame(['emit', 'terminate'], EntryController::$seen);
        self::assertSame([], core_shutdown_manager::$functions);

        core_shutdown_manager::run();

        self::assertSame(['emit', 'terminate'], EntryController::$seen, 'handle() registered no termination of its own.');
    }
}
