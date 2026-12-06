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
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessApiController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessPageController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * `decideForAction()` reads the requirements with the framework's reader and
 * decides on the plugin's own gate: with the main request while the kernel
 * handles one, otherwise with one callback request it pushes, pops and keeps
 * for the user it was built for.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelDecideForActionTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->globalsFor('/course/view.php', '');
    }

    #[Test]
    public function itUsesTheReaderAndTheMainRequest(): void
    {
        $stack = $this->stack();
        $main = Request::create('https://moodle.example/local/plugina/index.php');
        $stack->push($main);

        // The reader gives `manage` its capability: the map denies it.
        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertSame(AccessOutcome::CapabilityDenied, PluginAKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessPageController::class, 'secured'));

        self::assertSame($main, $stack->getCurrentRequest(), 'Nothing was pushed over the main request.');
        self::assertSame($main, $stack->pop());
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls'], 'The main request answered both decisions.');

        // Without a main request the callback request decides: a request of its own, checked once more.
        PluginAKernel::decideForAction(AccessPageController::class, 'secured');
        self::assertSame(2, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function outsideTheKernelItPushesOneRequestAndPopsIt(): void
    {
        $stack = $this->stack();

        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessPageController::class, 'secured'));

        self::assertNull($stack->getCurrentRequest(), 'The callback request is popped.');
    }

    #[Test]
    public function theCallbackRequestIsKept(): void
    {
        PluginAKernel::decideForAction(AccessPageController::class, 'secured');
        PluginAKernel::decideForAction(AccessPageController::class, 'manage');

        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls'], 'One request, one login check.');
    }

    #[Test]
    public function aUserSwitchBuildsANewCallbackRequest(): void
    {
        PluginAKernel::decideForAction(AccessPageController::class, 'secured');
        $GLOBALS['USER'] = (object) ['id' => 8, 'auth' => 'manual'];
        PluginAKernel::decideForAction(AccessPageController::class, 'secured');

        self::assertSame(2, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function eachKernelDecidesOnItsOwnGate(): void
    {
        EntryComposition::install(PluginBKernel::class, 'local_pluginb', static function (ContainerBuilder $builder): void {
            $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        }, entryRoutes: false);

        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertSame(AccessOutcome::CapabilityDenied, PluginBKernel::decideForAction(AccessPageController::class, 'manage'));
    }

    #[Test]
    public function theCsrfOptOutOfTheDecidedActionExemptsTheCallback(): void
    {
        $this->globalsFor('/course/view.php', '', 'POST');

        // A POST without a sesskey: refused unless the action itself opted out.
        self::assertSame(AccessOutcome::CsrfRejected, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessPageController::class, 'openOptOut'));
    }

    #[Test]
    public function theOptOutOfTheMainRequestDoesNotCarryToACallback(): void
    {
        $this->globalsFor('/local/plugina/index.php', '', 'POST');
        $stack = $this->stack();
        // The main request serves a route that opted out, cross-site and without a sesskey.
        $main = Request::create('https://moodle.example/local/plugina/index.php/open-opt-out', 'POST');
        $main->headers->set('Origin', 'https://evil.example');
        $main->attributes->set('_controller', [AccessPageController::class, 'openOptOut']);

        $stack->push($main);

        try {
            // A callback that decides a protected action in the same request is refused.
            self::assertSame(AccessOutcome::CsrfRejected, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
            self::assertSame(AccessOutcome::CsrfRejected, PluginAKernel::decideForAction(AccessPageController::class, 'mutate'));
        } finally {
            $stack->pop();
        }
    }

    #[Test]
    public function forceloginRefusesAGrantedPageToAVisitor(): void
    {
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        self::assertSame(AccessOutcome::LoginRequired, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
        // An API stays open, as on its route.
        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessApiController::class, 'hook'));
    }

    #[Test]
    public function forceloginKeepsARefusalOfTheGate(): void
    {
        $this->globalsFor('/course/view.php', '', 'POST');
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        // The gate refuses the public page for its missing sesskey: forcelogin
        // swaps only a granted decision, so the refusal stays the gate's own.
        self::assertSame(AccessOutcome::CsrfRejected, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
        // The same visitor on a granted page gets the login refusal.
        self::assertSame(AccessOutcome::LoginRequired, PluginAKernel::decideForAction(AccessPageController::class, 'openOptOut'));
    }

    #[Test]
    public function aPageDecisionFromAnApiMainRequestStillGetsForcelogin(): void
    {
        $GLOBALS['CFG']->forcelogin = 1;
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $stack = $this->stack();
        // The kernel serves an API route; a callback decides a public page action.
        $main = Request::create('https://moodle.example/local/plugina/index.php/api/hook');
        $main->attributes->set('_controller', [AccessApiController::class, 'hook']);

        $stack->push($main);

        try {
            self::assertSame(AccessOutcome::LoginRequired, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
            // The API action itself stays open, as on its route.
            self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessApiController::class, 'hook'));
        } finally {
            $stack->pop();
        }
    }

    #[Test]
    public function withoutForceloginAPublicPageIsGrantedToAVisitor(): void
    {
        $GLOBALS['__middag_test_require_login_refuses'] = true;

        self::assertSame(AccessOutcome::Granted, PluginAKernel::decideForAction(AccessPageController::class, 'open'));
    }

    private function stack(): RequestStack
    {
        $stack = PluginAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stack);

        return $stack;
    }
}
