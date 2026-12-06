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

use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * KernelPasses::register() reaches the framework's event registrar: the
 * dispatcher is a public service of the product's container, and the
 * kernel sets the same instance on the product's Model slot.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class EventRegistrarWiringTest extends KernelTestCase
{
    #[Test]
    public function kernelPassesReachTheEventRegistrar(): void
    {
        $dispatcher = ProductAKernel::get(EventDispatcherRegistrar::SERVICE_ID);

        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        self::assertSame($dispatcher, ProductAModel::getEventDispatcher());
    }
}
