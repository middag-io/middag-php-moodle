<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\EventListener;

use Middag\Moodle\Http\EventListener\MoodlePreHandleListener;
use Middag\Moodle\Tests\Http\Fixture\PreHandleProbe;
use Middag\Moodle\Tests\Http\Fixture\RecordingAuthenticator;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The pre-handle listener calls `preHandle()` on a Moodle controller after the
 * access gate and the controller lifecycle listener, and before the arguments
 * and the action. A request the gate refused never reaches it; the course and
 * enrolment check of `require_login($course, $cm)` runs there.
 *
 * @internal
 */
#[CoversClass(MoodlePreHandleListener::class)]
#[RunTestsInSeparateProcesses]
final class MoodlePreHandleListenerTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PreHandleProbe::$events = [];
        PreHandleProbe::$course = null;
        RecordingAuthenticator::$loggedIn = true;
        unset($GLOBALS['__middag_test_require_login']);

        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder): void {
                EntryComposition::withAccess($builder);
                $builder->register(PreHandleProbe::class, PreHandleProbe::class)
                    ->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
            },
            routes: ['probe' => ['/probe', [PreHandleProbe::class, 'show']]],
        );
    }

    #[Test]
    public function preHandleRunsAfterTheGate(): void
    {
        $response = $this->handle();

        self::assertSame('shown', $response->getContent());
        self::assertSame(['gate:check', 'setRequest', 'preHandle:request', 'action'], PreHandleProbe::$events);
    }

    #[Test]
    public function aRefusedRequestSkipsPreHandle(): void
    {
        RecordingAuthenticator::$loggedIn = false;

        $response = $this->handle();

        self::assertSame(401, $response->getStatusCode());
        self::assertNotContains('action', PreHandleProbe::$events);
        self::assertNotContains('setRequest', PreHandleProbe::$events);
        self::assertNotContains('preHandle:request', PreHandleProbe::$events);
    }

    #[Test]
    public function theCourseCheckRunsAfterTheGate(): void
    {
        PreHandleProbe::$course = 42;

        $this->handle();

        self::assertSame([42, false], \array_slice($GLOBALS['__middag_test_require_login'], 0, 2));
        self::assertSame(['gate:check', 'setRequest', 'preHandle:request', 'action'], PreHandleProbe::$events);
    }

    #[Test]
    public function theEnrolmentCheckRunsBeforeArgumentsAndAction(): void
    {
        PreHandleProbe::$course = 42;
        $dispatcher = ProductAKernel::container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(KernelEvents::CONTROLLER_ARGUMENTS, static function (): void {
            PreHandleProbe::$events[] = 'arguments';
        });

        $this->handle();

        self::assertSame(['gate:check', 'setRequest', 'preHandle:request', 'arguments', 'action'], PreHandleProbe::$events);
        self::assertArrayHasKey('__middag_test_require_login', $GLOBALS);
    }

    private function handle(): Response
    {
        $request = Request::create('/probe');
        $request->headers->set('Accept', 'application/json');

        return ProductAKernel::handleRequest($request);
    }
}
