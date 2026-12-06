<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Inertia;

use Closure;
use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Middag\Ui\Navigation\NavigationNode;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\ValueObject\SharedProps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Moodle shared props of a product: each is a closure resolved when a page
 * is built. The active navigation route is the `_route` attribute of the main
 * request; the library matches no URL of its own.
 *
 * @internal
 */
#[CoversClass(InertiaSharedProps::class)]
final class InertiaSharedPropsCoverageTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->saved = ['USER' => $GLOBALS['USER'] ?? null, 'PAGE' => $GLOBALS['PAGE'] ?? null];
        $GLOBALS['USER'] = (object) ['id' => 42, 'email' => 'ada@moodle.test'];
        $GLOBALS['PAGE'] = new stdClass();
    }

    protected function tearDown(): void
    {
        $GLOBALS['USER'] = $this->saved['USER'];
        $GLOBALS['PAGE'] = $this->saved['PAGE'];

        unset(
            $GLOBALS['__middag_test_user_picture_throw'],
            $GLOBALS['__middag_test_avatar_url'],
            $GLOBALS['__middag_test_fullname'],
            $GLOBALS['__middag_test_current_language'],
        );
    }

    #[Test]
    public function thePropsCarryTheUiKeysAndOnlyTheCostlyOnesAreLazy(): void
    {
        $props = $this->shared()->provide(Request::create('/'));
        $schema = SharedProps::jsonSchema();

        self::assertSame(['navigation', 'auth', 'theme', 'scope', 'locale'], array_keys($props));

        foreach ($props as $key => $value) {
            self::assertArrayHasKey($key, $schema['properties'], $key);
        }

        self::assertInstanceOf(Closure::class, $props['navigation']);
        self::assertInstanceOf(Closure::class, $props['auth']);
        self::assertIsString($props['locale']);

        // flash, errors and csrfToken come from the framework's listeners.
        self::assertArrayNotHasKey('flash', $props);
        self::assertArrayNotHasKey('errors', $props);
        self::assertArrayNotHasKey('csrfToken', $props);
    }

    #[Test]
    public function theActiveRouteIsTheRouteOfTheGivenRequest(): void
    {
        $asked = [];
        $registry = self::createStub(NavigationRegistryInterface::class);
        $registry->method('build')->willReturnCallback(static function (string $route) use (&$asked): NavigationTree {
            $asked[] = $route;

            return new NavigationTree([new NavigationNode(key: 'orders', label: 'Orders')], $route);
        });

        $main = Request::create('/orders');
        $main->attributes->set('_route', 'orders.index');
        $main->attributes->set('_route_params', ['id' => '5']);

        $payload = $this->shared($registry)->provide($main)['navigation']();

        self::assertSame(['orders.index'], $asked);
        self::assertSame('orders.index', $payload['activeKey']);
        self::assertSame('orders', $payload['tree'][0]['key']);
    }

    #[Test]
    public function withoutARouteTheActiveKeyIsEmpty(): void
    {
        $registry = self::createStub(NavigationRegistryInterface::class);
        $registry->method('build')->willReturnCallback(static fn (string $route): NavigationTree => new NavigationTree([], $route));

        self::assertSame('', $this->shared($registry)->navigation(Request::create('/'))->activeKey);
    }

    #[Test]
    public function withoutARegistryTheNavigationIsAnEmptyTree(): void
    {
        self::assertSame(['tree' => [], 'activeKey' => '', 'footer' => []], $this->shared()->provide(Request::create('/'))['navigation']());
    }

    #[Test]
    public function authCarriesTheUserWithAvatar(): void
    {
        $GLOBALS['__middag_test_fullname'] = 'Ada Lovelace';
        $GLOBALS['__middag_test_avatar_url'] = 'https://moodle.test/u/ada.png';

        $auth = $this->shared()->provide(Request::create('/'))['auth']();

        self::assertSame('42', $auth['id']);
        self::assertSame('Ada Lovelace', $auth['name']);
        self::assertSame('ada@moodle.test', $auth['email']);
        self::assertSame('https://moodle.test/u/ada.png', $auth['avatarUrl']);
    }

    #[Test]
    public function authOmitsAvatarAndEmailWhenUnavailable(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 7];
        $GLOBALS['__middag_test_user_picture_throw'] = true;

        $auth = $this->shared()->provide(Request::create('/'))['auth']();

        self::assertSame('7', $auth['id']);
        self::assertArrayNotHasKey('email', $auth);
        self::assertArrayNotHasKey('avatarUrl', $auth);
    }

    #[Test]
    public function themeScopeAndLocale(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'pt_br';
        $props = $this->shared()->provide(Request::create('/'));

        $theme = $props['theme'];
        self::assertSame(['strings'], array_keys($theme));
        self::assertEquals(new stdClass(), $theme['strings']);
        self::assertEquals(new stdClass(), $props['scope']);
        self::assertSame('pt_br', $props['locale']);
    }

    private function shared(?NavigationRegistryInterface $registry = null): InertiaSharedProps
    {
        return new InertiaSharedProps(new MoodleCapabilityMap(), $registry);
    }
}
