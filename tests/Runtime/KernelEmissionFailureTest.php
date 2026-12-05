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

use Closure;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingEmitter;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A throwable from `emit()` (a stream that fails halfway) or from
 * `terminate()` is logged by the kernel's error logger and not rethrown: the
 * status and part of the body are already sent, and Moodle's exception page
 * would be appended to a half-sent body. `terminate()` still runs after a
 * failed `emit()`.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelEmissionFailureTest extends EntryTestCase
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
    }

    #[Test]
    public function aFailedEmissionIsLoggedNotRethrownAndTerminateStillRuns(): void
    {
        RecordingEmitter::$fail = true;
        $this->onTerminate(static function (): void {
            EntryController::$seen[] = 'terminate';
        });

        ProductAKernel::handle('/local/producta/index.php');

        self::assertSame(['emit', 'terminate'], EntryController::$seen);
        $errors = array_values(array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === 'error'));
        self::assertCount(1, $errors);
        self::assertSame('the stream failed halfway', $errors[0]['context']['message']);
        self::assertInstanceOf(RuntimeException::class, $errors[0]['context']['exception']);
    }

    #[Test]
    public function aFailedTerminationIsLoggedAndNotRethrown(): void
    {
        $this->onTerminate(static function (): never {
            throw new RuntimeException('terminate failed');
        });

        ProductAKernel::handle('/local/producta/index.php');

        $errors = array_values(array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['level'] === 'error'));
        self::assertCount(1, $errors);
        self::assertSame('terminate failed', $errors[0]['context']['message']);
    }

    private function onTerminate(Closure $listener): void
    {
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::TERMINATE, $listener);
    }
}
