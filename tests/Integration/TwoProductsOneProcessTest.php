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

/**
 * Two products, the two fixture plugins, boot in one process of a real Moodle
 * site: each keeps its own kernel, request, container, gate, authenticator,
 * capability map, verifier, routes and session service.
 *
 * @internal
 */
#[CoversNothing]
final class TwoProductsOneProcessTest extends MoodleSiteTestCase
{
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
        self::assertNotSame(FixtureOne::get(CsrfTokenVerifierInterface::class), FixtureTwo::get(CsrfTokenVerifierInterface::class));
    }
}
