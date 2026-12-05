<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Session\RequestSessionListener;
use Middag\Framework\Http\Session\SaveSessionListener;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionController;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The kernel attaches the product's session with `Request::setSession()`
 * before the access gate runs, keeps a session its caller set, and registers
 * no save listener.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MoodleKernelSessionTest extends SessionEntryTestCase
{
    #[Test]
    public function theSessionIsAttachedBeforeTheGate(): void
    {
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $attach = null;
        $gate = null;

        foreach ([KernelEvents::REQUEST, KernelEvents::CONTROLLER] as $event) {
            foreach ($dispatcher->getListeners($event) as $listener) {
                $object = \is_array($listener) ? ($listener[0] ?? null) : $listener;

                if ($object instanceof RequestSessionListener) {
                    $attach = [$event, $dispatcher->getListenerPriority($event, $listener)];
                }

                if (\is_object($object) && $object::class === RouteAccessListener::class) {
                    $gate = [$event, $dispatcher->getListenerPriority($event, $listener)];
                }
            }
        }

        // kernel.request runs in full before kernel.controller, where the gate sits.
        self::assertSame([KernelEvents::REQUEST, 128], $attach);
        self::assertSame(KernelEvents::CONTROLLER, $gate[0] ?? null);

        $this->serveMain('/write');

        $session = ProductAKernel::get(HttpKernelFactory::SESSION_ID);
        self::assertInstanceOf(Session::class, $session);
        self::assertSame('yes', $session->get('written'));
    }

    #[Test]
    public function aSessionTheCallerSetIsKept(): void
    {
        $own = new Session(new MockArraySessionStorage());
        $request = Request::create('/plain');
        $request->setSession($own);

        ProductAKernel::handleRequest($request);

        self::assertSame($own, $request->getSession());
        self::assertTrue(SessionController::$seen['hasSession']);
    }

    #[Test]
    public function noSaveListenerIsRegistered(): void
    {
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        foreach ($dispatcher->getListeners() as $listeners) {
            foreach ($listeners as $listener) {
                $object = \is_array($listener) ? ($listener[0] ?? null) : $listener;
                self::assertNotInstanceOf(SaveSessionListener::class, $object);
            }
        }
    }
}
