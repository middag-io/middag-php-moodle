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

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPing;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A boot yields `CommandSerializer::class`, the recurring command catalog, the
 * default bus and the worker factory through the kernel's `get()`, and keeps
 * the transports private.
 *
 * @internal
 */
#[CoversClass(ProductAKernel::class)]
#[RunTestsInSeparateProcesses]
final class MessengerHostEntriesTest extends QueueTestCase
{
    #[Test]
    public function aBootYieldsTheHostEntriesTheTaskBasesRead(): void
    {
        self::assertInstanceOf(CommandSerializer::class, ProductAKernel::get(CommandSerializer::class));
        self::assertInstanceOf(WorkerFactory::class, ProductAKernel::get('middag.worker_factory'));
        self::assertInstanceOf(MessageBusInterface::class, ProductAKernel::get('messenger.bus.default'));

        $catalog = ProductAKernel::get(RecurringCommandCatalog::class);

        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);
        self::assertContains(RecurringPing::class, array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all()));
    }

    #[Test]
    public function theTransportsAndTheSerializerAliasStayPrivate(): void
    {
        foreach (['messenger.transport.async', 'messenger.transport.failed', 'messenger.default_serializer'] as $id) {
            try {
                ProductAKernel::get($id);
                self::fail(sprintf('%s must not be readable from outside the container.', $id));
            } catch (ServiceNotFoundException $exception) {
                self::assertStringContainsString($id, $exception->getMessage());
            }
        }
    }
}
