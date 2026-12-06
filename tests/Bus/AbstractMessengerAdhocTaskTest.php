<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

/**
 * `execute()` takes the kernel, reads the worker factory and the serializer by
 * id and runs the Worker over one envelope keyed by the transport name.
 *
 * @internal
 */
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[RunTestsInSeparateProcesses]
final class AbstractMessengerAdhocTaskTest extends QueueTestCase
{
    #[Test]
    public function executeTakesTheKernelAndRunsTheWorkerOverOneEnvelope(): void
    {
        $task = $this->dispatch(new QueuedCommand('first'));

        $task->execute();

        self::assertSame(['first'], QueuedCommandHandler::$handled);
        self::assertSame([], $this->logged('error'));
        self::assertSame([], $this->logged('critical'));
        self::assertInstanceOf(WorkerFactory::class, ProductAKernel::get('middag.worker_factory'));
    }

    #[Test]
    public function theTaskReadsTheSerializerByItsClassId(): void
    {
        self::assertInstanceOf(CommandSerializer::class, ProductAKernel::get(CommandSerializer::class));
        self::assertFalse(ProductAKernel::container()->has('messenger.default_serializer'));
    }
}
