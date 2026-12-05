<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use Middag\Framework\Http\EventListener\ControllerLifecycleListener;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\EventListener\RouteMiddlewareListener;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * No class of the adapter other than the framework gate decides access: the
 * listeners of `kernel.controller` run in the framework's order (gate 128,
 * token share 118, route middleware 64) and the adapter's pre-handle and the
 * framework's lifecycle listeners follow at 40. No adapter listener sits at 64
 * or above, and none runs before the gate.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class KernelListenerOrderTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            EntryComposition::withAccess($builder);
        });
    }

    #[Test]
    public function theListenersRunInTheFixedOrder(): void
    {
        $order = $this->controllerListeners();

        self::assertSame(128, $order[RouteAccessListener::class]);
        self::assertSame(118, $order[CsrfTokenShareListener::class]);
        self::assertSame(64, $order[RouteMiddlewareListener::class]);
        self::assertSame(40, $order[ControllerLifecycleListener::class]);
        self::assertSame(40, $order[MoodlePreHandleListener::class]);

        $sequence = array_keys($order);
        self::assertSame(RouteAccessListener::class, $sequence[0] === RouteAccessListener::class ? $sequence[0] : null, 'The gate runs first.');

        $position = static fn (string $class): int => (int) array_search($class, $sequence, true);
        self::assertLessThan($position(CsrfTokenShareListener::class), $position(RouteAccessListener::class));
        self::assertLessThan($position(RouteMiddlewareListener::class), $position(CsrfTokenShareListener::class));
        self::assertLessThan($position(ControllerLifecycleListener::class), $position(RouteMiddlewareListener::class));
        self::assertLessThan($position(MoodlePreHandleListener::class), $position(ControllerLifecycleListener::class), 'The request is handed to the controller before preHandle() runs.');
    }

    #[Test]
    public function noAdapterListenerSitsAtSixtyFourOrAbove(): void
    {
        $dispatcher = $this->dispatcher();

        foreach (array_keys($dispatcher->getListeners()) as $event) {
            foreach ($dispatcher->getListeners((string) $event) as $listener) {
                $object = $listener[0] ?? null;

                if (\is_object($object) && str_starts_with($object::class, 'Middag\Moodle\\')) {
                    self::assertSame(KernelEvents::CONTROLLER, $event, $object::class . ' listens to ' . $event);
                    self::assertLessThan(64, $dispatcher->getListenerPriority((string) $event, $listener), $object::class);
                }
            }
        }
    }

    #[Test]
    public function noStepRunsBeforeTheGate(): void
    {
        $dispatcher = $this->dispatcher();
        $gate = $this->controllerListeners()[RouteAccessListener::class];

        foreach ([KernelEvents::REQUEST, KernelEvents::CONTROLLER] as $event) {
            foreach ($dispatcher->getListeners($event) as $listener) {
                $object = $listener[0] ?? null;

                if (\is_object($object) && str_starts_with($object::class, 'Middag\Moodle\\')) {
                    self::assertLessThan($gate, $dispatcher->getListenerPriority($event, $listener), $object::class . ' runs before the gate on ' . $event);
                }
            }
        }

        self::assertSame(
            [],
            array_filter(
                array_map(static fn (array $listener): mixed => \is_object($listener[0] ?? null) ? $listener[0]::class : null, $dispatcher->getListeners(KernelEvents::REQUEST)),
                static fn (mixed $class): bool => \is_string($class) && str_starts_with($class, 'Middag\Moodle\\'),
            ),
            'The adapter registers no listener on kernel.request: the token step is inside the authenticator.',
        );
    }

    /**
     * @return array<class-string, int> the priority of each `kernel.controller` listener, in call order
     */
    private function controllerListeners(): array
    {
        $dispatcher = $this->dispatcher();
        $order = [];

        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER) as $listener) {
            $object = $listener[0] ?? null;

            if (\is_object($object)) {
                $order[$object::class] ??= $dispatcher->getListenerPriority(KernelEvents::CONTROLLER, $listener);
            }
        }

        return $order;
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
