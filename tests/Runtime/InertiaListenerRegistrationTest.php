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
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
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

    #[Test]
    public function theListenerRecordsItsRequestByIdentity(): void
    {
        $this->runAsProductA('/hello');
        $main = $this->captureMainRequest(ProductAKernel::class);

        ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertInstanceOf(Request::class, $main->request);
        $listener = $this->listener(ProductAKernel::class);
        self::assertTrue($listener->isRecorded($main->request));
        self::assertFalse($listener->isRecorded(clone $main->request), 'an equal request is not the recorded one');
        self::assertFalse($listener->isRecorded($main->request->duplicate()));
    }

    #[Test]
    public function thePageIsBuiltOnKernelViewAt8(): void
    {
        $this->runAsProductA('/listener-page');
        $_SERVER['HTTP_X_INERTIA'] = 'true';
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        self::assertSame(8, $dispatcher->getListenerPriority(KernelEvents::VIEW, [$this->listener(ProductAKernel::class), 'onView']));

        $response = ProductAKernel::handleReturning('/local/producta/index.php');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $page = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Page', $page['component'] ?? null);
        self::assertSame('action', $page['props']['from'] ?? null);
    }

    #[Test]
    public function anUnrecordedRequestThrowsAndNamesTheRoute(): void
    {
        // A guest product's request inside product A's request.
        $this->script->plugin('productb');
        $failure = $this->nestedInertia(ProductBKernel::class, static fn (Request $request): Request => Request::create('/listener-page'));

        self::assertInstanceOf(LogicException::class, $failure->throwable);
        self::assertStringContainsString('"listener_page"', $failure->throwable->getMessage());
        self::assertFalse($failure->read, 'the shared props were read before the refusal');
    }

    #[Test]
    public function aDuplicatedRequestThrows(): void
    {
        // The serving product handles a duplicate of its own main request.
        $failure = $this->nestedInertia(ProductAKernel::class, static fn (Request $request): Request => $request->duplicate(attributes: [], server: ['REQUEST_URI' => '/local/producta/index.php/listener-page', 'PHP_SELF' => '/local/producta/index.php/listener-page'] + $request->server->all()));

        self::assertInstanceOf(LogicException::class, $failure->throwable);
        self::assertStringContainsString('"listener_page"', $failure->throwable->getMessage());
        self::assertFalse($failure->read);
    }

    /**
     * Product A serves /nested, whose action has `$kernel` handle the request
     * `$inner` builds; the inner route answers an Inertia page. Returns the
     * throwable of the inner handling and whether a shared prop was read.
     *
     * @param class-string<Kernel>      $kernel
     * @param Closure(Request): Request $inner
     */
    private function nestedInertia(string $kernel, Closure $inner): stdClass
    {
        $this->runAsProductA('/nested');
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

        ProductAKernel::handleReturning('/local/producta/index.php');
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

        self::fail('The product has no Inertia listener.');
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
