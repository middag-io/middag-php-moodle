<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use core\notification;
use core\session\manager;
use local_fixtureone\app\HomeController as PageOne;
use local_fixtureone\app\Kernel as FixtureOne;
use local_fixturetwo\app\HomeController as PageTwo;
use local_fixturetwo\app\Kernel as FixtureTwo;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Integration\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Two products, the two fixture plugins, boot in one process of a real Moodle
 * site: each keeps its own kernel, container, gate, capability map, verifier
 * and session bags, and both share Moodle's sesskey and notification queue.
 *
 * @internal
 */
#[CoversNothing]
final class TwoProductsOneProcessTest extends MoodleSiteTestCase
{
    protected function tearDown(): void
    {
        foreach ([$this->session(FixtureOne::class), $this->session(FixtureTwo::class)] as $session) {
            $session->getFlashBag()->clear();
            $session->remove('integration.intended');
        }

        notification::fetch();
        parent::tearDown();
    }

    #[Test]
    public function eachProductHasItsOwnKernelAndRequest(): void
    {
        self::assertNotSame(FixtureOne::container(), FixtureTwo::container());
        self::assertNotSame(FixtureOne::request(), FixtureTwo::request());

        // A callback of the second product, called after the first booted,
        // resolves the second product's own kernel.
        self::assertSame('local_fixtureone', FixtureOne::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::component()->componentName());
        self::assertSame('local_fixturetwo', FixtureTwo::get(HostComponentContextInterface::class)->componentName());
    }

    #[Test]
    public function eachProductResolvesOnlyItsOwnGate(): void
    {
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::ACCESS_GATE_ID), FixtureTwo::get(HttpKernelFactory::ACCESS_GATE_ID));
        self::assertNotSame(FixtureOne::get(MoodleAuthenticator::class), FixtureTwo::get(MoodleAuthenticator::class));
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
    }

    #[Test]
    public function capabilitiesAreMappedPerProduct(): void
    {
        $mapOne = FixtureOne::get(MoodleCapabilityMap::class);
        $mapTwo = FixtureTwo::get(MoodleCapabilityMap::class);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapOne);
        self::assertInstanceOf(MoodleCapabilityMap::class, $mapTwo);
        self::assertSame('local/fixtureone:view', $mapOne->capabilityFor(FixtureComposition::VIEW_KEY));
        self::assertSame('local/fixturetwo:view', $mapTwo->capabilityFor(FixtureComposition::VIEW_KEY));

        // The same domain key, granted through the first product's capability
        // only: the first product's page opens, the second's is refused.
        manager::set_user($this->userWith(['local/fixtureone:view']));

        self::assertSame(AccessOutcome::Granted, FixtureOne::decideForAction(PageOne::class, 'index'));
        self::assertSame(AccessOutcome::CapabilityDenied, FixtureTwo::decideForAction(PageTwo::class, 'index'));
    }

    #[Test]
    public function theSesskeyIsSharedAndEachProductVerifiesWithItsOwnAuthenticator(): void
    {
        $one = FixtureOne::get(CsrfTokenVerifierInterface::class);
        $two = FixtureTwo::get(CsrfTokenVerifierInterface::class);
        self::assertInstanceOf(CsrfTokenVerifierInterface::class, $one);
        self::assertInstanceOf(CsrfTokenVerifierInterface::class, $two);

        $request = FixtureOne::request();
        self::assertSame(sesskey(), $one->getToken($request, 'integration'));
        self::assertSame(sesskey(), $two->getToken(FixtureTwo::request(), 'integration'));

        // Neither product's authenticator holds the other's stateless state.
        $authOne = FixtureOne::get(MoodleAuthenticator::class);
        $authTwo = FixtureTwo::get(MoodleAuthenticator::class);
        self::assertInstanceOf(MoodleAuthenticator::class, $authOne);
        self::assertInstanceOf(MoodleAuthenticator::class, $authTwo);
        self::assertNotSame($authOne, $authTwo);
        self::assertFalse($authOne->isStateless($request));
        self::assertFalse($authTwo->isStateless($request));
    }

    #[Test]
    public function noCrossRead(): void
    {
        $routesOne = FixtureOne::routing()->getRoutes();
        $routesTwo = FixtureTwo::routing()->getRoutes();

        self::assertNotNull($routesOne->get(PageOne::ROUTE_INDEX));
        self::assertNull($routesOne->get(PageTwo::ROUTE_INDEX));
        self::assertNotNull($routesTwo->get(PageTwo::ROUTE_INDEX));
        self::assertNull($routesTwo->get(PageOne::ROUTE_INDEX));

        self::assertNotSame(FixtureOne::get('cache.app'), FixtureTwo::get('cache.app'));
        self::assertNotSame(FixtureOne::get(HttpKernelFactory::SESSION_ID), FixtureTwo::get(HttpKernelFactory::SESSION_ID));
    }

    #[Test]
    public function aFlashOfOneProductIsNeverReadByTheOther(): void
    {
        $one = $this->session(FixtureOne::class);
        $two = $this->session(FixtureTwo::class);

        $one->getFlashBag()->add('success', 'from one');
        $one->getFlashBag()->set('errors', ['title' => 'Title is required.']);
        $one->set('integration.intended', '/local/fixtureone/index.php');

        self::assertSame([], $two->getFlashBag()->peekAll());
        self::assertFalse($two->has('integration.intended'));

        self::assertSame(['from one'], $one->getFlashBag()->peek('success'));
        self::assertSame([['title' => 'Title is required.']], $one->getFlashBag()->peek('errors'));
        self::assertSame('/local/fixtureone/index.php', $one->get('integration.intended'));
    }

    #[Test]
    public function theNotificationQueueAndTheSesskeyAreSiteWide(): void
    {
        $one = FixtureOne::get(CsrfTokenVerifierInterface::class);
        $two = FixtureTwo::get(CsrfTokenVerifierInterface::class);
        self::assertInstanceOf(CsrfTokenVerifierInterface::class, $one);
        self::assertInstanceOf(CsrfTokenVerifierInterface::class, $two);
        self::assertSame($one->getToken(FixtureOne::request(), 'a'), $two->getToken(FixtureTwo::request(), 'b'));

        // A notification queued while one product runs is in Moodle's one
        // queue, which neither product's bags hold.
        notification::success('site-wide');
        self::assertSame([], $this->session(FixtureTwo::class)->getFlashBag()->peekAll());
        self::assertSame([], $this->session(FixtureOne::class)->getFlashBag()->peekAll());

        $messages = array_map(static fn (\core\output\notification $n): string => (string) $n->get_message(), notification::fetch());
        self::assertContains('site-wide', $messages);
    }

    /**
     * @param class-string<FixtureOne|FixtureTwo> $kernel
     */
    private function session(string $kernel): SessionInterface
    {
        $session = $kernel::get(HttpKernelFactory::SESSION_ID);
        self::assertInstanceOf(SessionInterface::class, $session);

        return $session;
    }
}
