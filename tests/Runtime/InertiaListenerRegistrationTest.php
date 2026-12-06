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

use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Inertia\InertiaRequestListener;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The framework's Inertia listener in each product container (MDL-026, FW-016):
 * it writes the whole Inertia state at priority 384 on the serving product's
 * main request, with that product's shared props providers, and a guest
 * product's listener writes nothing.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class InertiaListenerRegistrationTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProductBComposition::install();
        $GLOBALS['USER'] ??= (object) ['id' => 7, 'email' => '', 'auth' => 'manual'];
    }

    #[Test]
    public function theListenerRunsAt384OnTheMainRequestOnly(): void
    {
        $this->runAsProductA('/hello');
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $priorities = [];

        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof InertiaRequestListener) {
                $priorities[] = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            }
        }

        self::assertSame([384], $priorities);

        ProductAKernel::handleReturning('/local/producta/index.php');

        $stack = ProductAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stack);
        self::assertTrue(InertiaFactory::isBound($stack), "The serving product's listener bound its request stack.");
        // The product's provider shared its props on that request.
        self::assertArrayHasKey('locale', InertiaManager::getShared());
        self::assertArrayHasKey('auth', InertiaManager::getShared());
    }

    #[Test]
    public function aGuestProductWritesNoInertiaState(): void
    {
        $this->runAsProductA('/hello');
        $this->script->plugin('productb');

        ProductAKernel::handleReturning('/local/producta/index.php');
        $shared = InertiaManager::getShared();

        // Product B enters during product A's request: a sub-request of its own kernel.
        ProductBKernel::handleReturning('/local/producta/index.php');

        $stackA = ProductAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        $stackB = ProductBKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stackA);
        self::assertInstanceOf(RequestStack::class, $stackB);
        self::assertTrue(InertiaFactory::isBound($stackA), "The guest product did not rebind the serving product's stack.");
        self::assertFalse(InertiaFactory::isBound($stackB));
        self::assertSame(array_keys($shared), array_keys(InertiaManager::getShared()), 'The guest product shared nothing.');
    }
}
