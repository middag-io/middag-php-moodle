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

use core\session\manager;
use dml_exception;
use LogicException;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessApiController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessPageController;
use Middag\Moodle\Tests\Http\Security\Fixture\AccessTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use webservice;

/**
 * A user callback outside the kernel decides on its product's own gate
 * through `Kernel::decideForAction()`, and never authenticates a token.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[CoversClass(MoodleAuthenticator::class)]
#[RunTestsInSeparateProcesses]
final class HostCallbackGateTest extends AccessTestCase
{
    #[Test]
    public function aCallbackNeverAuthenticatesAToken(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        $this->asCallbackOf('/webservice/pluginfile.php', ['wstoken' => 'tok'], ['HTTP_AUTHORIZATION' => 'Bearer tok']);
        $this->tokensAreAccepted();

        self::assertSame(AccessOutcome::Granted, ProductAKernel::decideForAction(AccessApiController::class, 'orders'));
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
        self::assertSame(7, $GLOBALS['USER']->id);
    }

    #[Test]
    public function aTokenInTheQueryOfAnotherEntryDoesNotChangeTheUser(): void
    {
        \define('NO_MOODLE_COOKIES', true);
        $this->install(['shop_api']);
        // Moodle's own cookieless entry, with a token in its query.
        $this->asCallbackOf('/lib/ajax/service-nologin.php', ['wstoken' => 'tok']);
        $this->tokensAreAccepted();
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        $GLOBALS['USER'] = (object) ['id' => 0];

        self::assertSame(AccessOutcome::LoginRequired, ProductAKernel::decideForAction(AccessPageController::class, 'secured'));
        self::assertSame(0, $GLOBALS['USER']->id);
        self::assertArrayNotHasKey('__middag_test_token_seen', $GLOBALS);
    }

    #[Test]
    public function checkWithAnEmptyStackThrows(): void
    {
        $authenticator = new MoodleAuthenticator(new RequestStack(), ['shop_api']);

        try {
            $authenticator->check();
            self::fail('check() answered without a request.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('RequestStack', $logicException->getMessage());
        }

        // No process-wide answer was kept either.
        self::assertFalse($authenticator->isStateless(new Request()));
    }

    #[Test]
    public function aChangedUserIsCheckedAgain(): void
    {
        $this->asCallbackOf('/course/view.php');

        ProductAKernel::decideForAction(AccessPageController::class, 'secured');
        ProductAKernel::decideForAction(AccessPageController::class, 'secured');
        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);

        $GLOBALS['USER'] = (object) ['id' => 8];
        ProductAKernel::decideForAction(AccessPageController::class, 'secured');
        self::assertSame(2, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function aUserCallbackRunsOnlyOnGranted(): void
    {
        $this->asCallbackOf('/course/view.php');
        $navigation = (static fn (): ?string => ProductAKernel::decideForAction(AccessPageController::class, 'manage') === AccessOutcome::Granted ? 'node' : null);

        self::assertSame('node', $navigation());

        $GLOBALS['__middag_test_has_capability'] = false;
        self::assertSame(AccessOutcome::CapabilityDenied, ProductAKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertNull($navigation());

        $GLOBALS['USER'] = (object) ['id' => 9];
        $GLOBALS['__middag_test_require_login_refuses'] = true;
        self::assertSame(AccessOutcome::LoginRequired, ProductAKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertNull($navigation());
    }

    #[Test]
    public function aRefusedCallbackDoesNothing(): void
    {
        $this->asCallbackOf('/course/view.php');
        $GLOBALS['__middag_test_has_capability'] = false;
        $state = ['read' => 0, 'written' => 0];

        // The callback shape of the table: decide first, then read and change.
        $callback = static function () use (&$state): bool {
            if (ProductAKernel::decideForAction(AccessPageController::class, 'manage') !== AccessOutcome::Granted) {
                return false;
            }

            ++$state['read'];
            ++$state['written'];

            return true;
        };

        self::assertFalse($callback());
        self::assertSame(['read' => 0, 'written' => 0], $state);
    }

    #[Test]
    public function decideForActionUsesTheEntryRequest(): void
    {
        // Behind a TLS proxy: the PHP globals say http and a forged host.
        $GLOBALS['CFG']->sslproxy = 1;
        $this->asCallbackOf('/course/view.php', server: ['REQUEST_METHOD' => 'POST', 'HTTP_ORIGIN' => 'https://moodle.example']);
        $_POST = ['sesskey' => self::SESSKEY];

        // The same-origin check passes only for a request on the wwwroot origin.
        self::assertSame(AccessOutcome::Granted, ProductAKernel::decideForAction(AccessPageController::class, 'secured'));

        unset($GLOBALS['CFG']->sslproxy);
    }

    #[Test]
    public function decideForActionGivesTheAuthenticatorItsRequest(): void
    {
        $this->asCallbackOf('/course/view.php');
        $stack = ProductAKernel::get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(RequestStack::class, $stack);

        // check() throws with an empty stack: a decision proves it had one.
        self::assertSame(AccessOutcome::Granted, ProductAKernel::decideForAction(AccessPageController::class, 'secured'));
        self::assertNull($stack->getMainRequest(), 'the request is popped in finally');

        $GLOBALS['__middag_test_require_login_throws'] = new dml_exception('dbconnectionfailed');
        $USER = $GLOBALS['USER'];
        $GLOBALS['USER'] = (object) ['id' => 11];
        self::assertSame(AccessOutcome::LoginRequired, ProductAKernel::decideForAction(AccessPageController::class, 'secured'));
        self::assertNull($stack->getMainRequest(), 'popped after a failure too');
        $GLOBALS['USER'] = $USER;
    }

    #[Test]
    public function aCallbackOutsideTheKernelChecksOnce(): void
    {
        $this->asCallbackOf('/course/view.php');

        foreach (['secured', 'manage', 'undeclared'] as $action) {
            self::assertSame(AccessOutcome::Granted, ProductAKernel::decideForAction(AccessPageController::class, $action));
        }

        self::assertSame(1, $GLOBALS['__middag_test_require_login_calls']);
    }

    #[Test]
    public function aCallbackOfTheSecondProductDecidesOnItsOwnGate(): void
    {
        // Product B maps no capability: its gate denies what A's grants.
        EntryComposition::install(ProductBKernel::class, 'local_productb', static function (ContainerBuilder $builder): void {
            $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        }, entryRoutes: false);
        $this->asCallbackOf('/local/producta/index.php');

        self::assertSame(AccessOutcome::Granted, ProductAKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertSame(AccessOutcome::CapabilityDenied, ProductBKernel::decideForAction(AccessPageController::class, 'manage'));
        self::assertNotSame(ProductAKernel::container(), ProductBKernel::container());
    }

    /**
     * The PHP globals of a Moodle script that fires a callback of the product.
     *
     * @param array<string, string> $query
     * @param array<string, string> $server
     */
    private function asCallbackOf(string $script, array $query = [], array $server = []): void
    {
        $this->globalsFor($script, '', $server['REQUEST_METHOD'] ?? 'GET');
        $_GET = $query;
        $_SERVER['QUERY_STRING'] = http_build_query($query);

        foreach ($server as $name => $value) {
            $_SERVER[$name] = $value;
        }
    }

    private function tokensAreAccepted(): void
    {
        webservice::$handler = static function (string $token): array {
            $GLOBALS['__middag_test_token_seen'][] = $token;
            manager::set_user((object) ['id' => 42]);

            return ['service' => (object) ['shortname' => 'shop_api']];
        };
    }
}
