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
use Middag\Framework\Http\EventListener\InertiaResponseListener;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\EventListener\RouteMiddlewareListener;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;
use Middag\Moodle\Http\Security\MoodleApiFormatListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleXsrfCookieListener;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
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
 * or above, and none runs before the gate. The framework may note there which
 * action the route has, which decides nothing. Outside `kernel.controller` the
 * adapter has four listeners that decide no access: the authenticator marks
 * the request its kernel handles as the main request, the API listener marks an
 * API route as JSON, the flash listener merges Moodle's notification queue into
 * the `flash` prop, and the cookie listener applies Moodle's rules to the
 * `XSRF-TOKEN` cookie on the response.
 *
 * @internal
 */
#[RunTestsInSeparateProcesses]
final class KernelListenerOrderTest extends EntryTestCase
{
    /** The adapter listeners outside kernel.controller, none of which decides access. */
    private const array EVENTS = [
        MoodleAuthenticator::class => [KernelEvents::REQUEST, KernelEvents::CONTROLLER, KernelEvents::EXCEPTION],
        MoodleApiFormatListener::class => KernelEvents::REQUEST,
        MoodleFlashShareListener::class => KernelEvents::REQUEST,
        MoodleXsrfCookieListener::class => KernelEvents::RESPONSE,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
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
                    self::assertContains($event, (array) (self::EVENTS[$object::class] ?? KernelEvents::CONTROLLER), $object::class . ' listens to ' . $event);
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
                static fn (mixed $class): bool => \is_string($class) && str_starts_with($class, 'Middag\Moodle\\') && !\in_array(KernelEvents::REQUEST, (array) (self::EVENTS[$class] ?? []), true),
            ),
            'The adapter decides nothing on kernel.request: the token step is inside the authenticator.',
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

            // It only notes the action, and may do so before the gate.
            if (\is_object($object) && !$object instanceof InertiaResponseListener) {
                $order[$object::class] ??= $dispatcher->getListenerPriority(KernelEvents::CONTROLLER, $listener);
            }
        }

        return $order;
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = PluginAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }
}
