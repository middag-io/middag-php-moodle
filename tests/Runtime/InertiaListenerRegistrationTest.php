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
use LogicException;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaFactory;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Inertia\InertiaRequestListener;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryController;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The framework's Inertia listener in each plugin container (MDL-026, FW-016):
 * it writes the whole Inertia state at priority 384 on the serving plugin's
 * main request, with that plugin's shared props providers, and a guest
 * plugin's listener writes nothing.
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

        PluginBComposition::install();
        $GLOBALS['USER'] ??= (object) ['id' => 7, 'email' => '', 'auth' => 'manual'];
    }

    #[Test]
    public function theListenerRunsAt384OnTheMainRequestOnly(): void
    {
        $this->runAsPluginA('/hello');
        $dispatcher = PluginAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $priorities = [];

        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof InertiaRequestListener) {
                $priorities[] = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            }
        }

        self::assertSame([384], $priorities);

        PluginAKernel::handleReturning('/local/plugina/index.php');

        $stack = PluginAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stack);
        self::assertTrue(InertiaFactory::isBound($stack), "The serving plugin's listener bound its request stack.");
        // The plugin's provider shared its props on that request.
        self::assertArrayHasKey('locale', InertiaManager::getShared());
        self::assertArrayHasKey('auth', InertiaManager::getShared());
    }

    #[Test]
    public function aGuestPluginWritesNoInertiaState(): void
    {
        $this->runAsPluginA('/hello');
        $this->script->plugin('pluginb');

        PluginAKernel::handleReturning('/local/plugina/index.php');
        $shared = InertiaManager::getShared();

        // Plugin B enters during plugin A's request: a sub-request of its own kernel.
        PluginBKernel::handleReturning('/local/plugina/index.php');

        $stackA = PluginAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        $stackB = PluginBKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stackA);
        self::assertInstanceOf(RequestStack::class, $stackB);
        self::assertTrue(InertiaFactory::isBound($stackA), "The guest plugin did not rebind the serving plugin's stack.");
        self::assertFalse(InertiaFactory::isBound($stackB));
        self::assertSame(array_keys($shared), array_keys(InertiaManager::getShared()), 'The guest plugin shared nothing.');
    }

    #[Test]
    public function theListenerRecordsItsRequestByIdentity(): void
    {
        $this->runAsPluginA('/hello');
        $main = $this->captureMainRequest(PluginAKernel::class);

        PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertInstanceOf(Request::class, $main->request);
        $listener = $this->listener(PluginAKernel::class);
        self::assertTrue($listener->isRecorded($main->request));
        self::assertFalse($listener->isRecorded(clone $main->request), 'an equal request is not the recorded one');
        self::assertFalse($listener->isRecorded($main->request->duplicate()));
    }

    #[Test]
    public function thePageIsBuiltOnKernelViewAt8(): void
    {
        $this->runAsPluginA('/listener-page');
        $_SERVER['HTTP_X_INERTIA'] = 'true';
        $dispatcher = PluginAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        self::assertSame(8, $dispatcher->getListenerPriority(KernelEvents::VIEW, [$this->listener(PluginAKernel::class), 'onView']));

        $response = PluginAKernel::handleReturning('/local/plugina/index.php');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $page = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Page', $page['component'] ?? null);
        self::assertSame('action', $page['props']['from'] ?? null);
    }

    #[Test]
    public function anUnrecordedRequestThrowsAndNamesTheRoute(): void
    {
        // A guest plugin's request inside plugin A's request.
        $this->script->plugin('pluginb');
        $failure = $this->nestedInertia(PluginBKernel::class, static fn (Request $request): Request => Request::create('/listener-page'));

        self::assertInstanceOf(LogicException::class, $failure->throwable);
        self::assertStringContainsString('"listener_page"', $failure->throwable->getMessage());
        self::assertFalse($failure->read, 'the shared props were read before the refusal');
    }

    #[Test]
    public function aDuplicatedRequestThrows(): void
    {
        // The serving plugin handles a duplicate of its own main request.
        $failure = $this->nestedInertia(PluginAKernel::class, static fn (Request $request): Request => $request->duplicate(attributes: [], server: ['REQUEST_URI' => '/local/plugina/index.php/listener-page', 'PHP_SELF' => '/local/plugina/index.php/listener-page'] + $request->server->all()));

        self::assertInstanceOf(LogicException::class, $failure->throwable);
        self::assertStringContainsString('"listener_page"', $failure->throwable->getMessage());
        self::assertFalse($failure->read);
    }

    /**
     * Plugin A serves /nested, whose action has `$kernel` handle the request
     * `$inner` builds; the inner route answers an Inertia page. Returns the
     * throwable of the inner handling and whether a shared prop was read.
     *
     * @param class-string<Kernel>      $kernel
     * @param Closure(Request): Request $inner
     */
    private function nestedInertia(string $kernel, Closure $inner): stdClass
    {
        $this->runAsPluginA('/nested');
        $failure = (object) ['throwable' => null, 'read' => false];
        $dispatcher = $kernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::EXCEPTION, static function (ExceptionEvent $event) use ($failure): void {
            $failure->throwable ??= $event->getThrowable();
        }, 1000);

        EntryController::$inside = static function (Request $request) use ($kernel, $inner, $failure): Response {
            InertiaManager::share('probe', static function () use ($failure): string {
                $failure->read = true;

                return 'read';
            });

            $inner = $inner($request);
            $inner->headers->set('X-Inertia', 'true');

            return $kernel::handleRequest($inner);
        };

        PluginAKernel::handleReturning('/local/plugina/index.php');
        self::assertContains('inertia', EntryController::$seen, 'the inner action did not run');

        return $failure;
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function listener(string $kernel): InertiaRequestListener
    {
        $dispatcher = $kernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof InertiaRequestListener) {
                return $listener[0];
            }
        }

        self::fail('The plugin has no Inertia listener.');
    }

    /**
     * @param class-string<Kernel> $kernel
     */
    private function captureMainRequest(string $kernel): stdClass
    {
        $main = (object) ['request' => null];
        $dispatcher = $kernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event) use ($main): void {
            if ($event->isMainRequest()) {
                $main->request = $event->getRequest();
            }
        }, 1000);

        return $main;
    }
}
