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
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\ArraySession;
use Middag\Framework\Http\Session\FlashBag;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Runtime\ContainerFactory;
use Middag\Moodle\Runtime\Kernel;
use Middag\Ui\Form\FieldMessage;
use Middag\Ui\Form\FormErrors;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Middag\Ui\Navigation\NavigationNode;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\Enum\Emphasis;
use Middag\Ui\Shared\Enum\Tone;
use Middag\Ui\Shared\ValueObject\SharedProps;
use Middag\Ui\Shared\ValueObject\Translatable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Coverage for the Inertia shared-props registrar.
 *
 * register() shares eight props into the framework InertiaManager; the four
 * closure-backed builders (navigation, auth, theme, scope, flash, errors) and the
 * lazy csrfToken/locale values are exercised by invoking the shared closures. The
 * navigation builder resolves the active route through a Kernel injected via
 * reflection (mirroring the kernel test recipe), so every resolveCurrentRoute()
 * branch — matched route, null context, ResourceNotFound, generic Throwable —
 * is reachable without a real boot.
 *
 * @internal
 */
#[CoversClass(InertiaSharedProps::class)]
final class InertiaSharedPropsCoverageTest extends TestCase
{
    private mixed $prevUser = null;

    private mixed $prevPage = null;

    private mixed $prevSession = null;

    /** @var array<string, mixed> */
    private array $prevServer = [];

    protected function setUp(): void
    {
        $this->prevUser = $GLOBALS['USER'] ?? null;
        $this->prevPage = $GLOBALS['PAGE'] ?? null;
        $this->prevSession = $GLOBALS['SESSION'] ?? null;
        $this->prevServer = $_SERVER;

        $this->resetKernelWorld();

        $_SERVER['HTTP_HOST'] = 'moodle.test';
        $_SERVER['SERVER_NAME'] = 'moodle.test';
        $_SERVER['SERVER_PORT'] = '80';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['SCRIPT_NAME'], $_SERVER['PHP_SELF'], $_SERVER['ORIG_SCRIPT_NAME']);
    }

    protected function tearDown(): void
    {
        $this->resetKernelWorld();

        $GLOBALS['USER'] = $this->prevUser;
        $GLOBALS['PAGE'] = $this->prevPage;
        $GLOBALS['SESSION'] = $this->prevSession;
        $_SERVER = $this->prevServer;

        unset(
            $GLOBALS['__middag_test_config'],
            $GLOBALS['__middag_test_has_capability'],
            $GLOBALS['__middag_test_undefined_capabilities'],
            $GLOBALS['__middag_test_capabilities_asked'],
            $GLOBALS['__middag_test_capability_info_showdebug'],
            $GLOBALS['__middag_test_user_picture_throw'],
            $GLOBALS['__middag_test_avatar_url'],
            $GLOBALS['__middag_test_fullname'],
            $GLOBALS['__middag_test_current_language'],
        );
    }

    // --------------------------------------------------------------------- //
    // register()                                                            //
    // --------------------------------------------------------------------- //

    #[Test]
    public function registerSharesAllEightPropsWithoutVersion(): void
    {
        $GLOBALS['__middag_test_current_language'] = 'pt_br';

        InertiaSharedProps::register();

        $shared = InertiaManager::getShared();

        self::assertSame(
            ['navigation', 'auth', 'theme', 'scope', 'flash', 'errors', 'csrfToken', 'locale'],
            array_keys($shared),
        );
        self::assertArrayNotHasKey('version', $shared);

        // Closure-backed props stay lazy (raw closures, not yet resolved).
        self::assertInstanceOf(Closure::class, $shared['navigation']);
        self::assertInstanceOf(Closure::class, $shared['auth']);
        self::assertInstanceOf(Closure::class, $shared['theme']);
        self::assertInstanceOf(Closure::class, $shared['scope']);
        self::assertInstanceOf(Closure::class, $shared['flash']);

        // csrfToken stays lazy too: it is the Moodle sesskey, read per request.
        self::assertInstanceOf(Closure::class, $shared['csrfToken']);

        // locale resolves through the lazy closure to the current language.
        self::assertSame('pt_br', ($shared['locale'])());
    }

    // --------------------------------------------------------------------- //
    // navigation closure + buildNavigation() + resolveCurrentRoute()        //
    // --------------------------------------------------------------------- //

    #[Test]
    public function navigationClosureBuildsTreeWithTheMatchedActiveRoute(): void
    {
        $routes = new RouteCollection();
        $routes->add('audience.segments.index', new Route('/nav-active'));
        $this->injectKernel($this->routerWith($routes, new RequestContext()));

        $captured = null;
        $registry = $this->registry(static function (string $route) use (&$captured): NavigationTree {
            $captured = $route;

            return new NavigationTree([new NavigationNode(key: 'audience', label: 'Audience')], $route);
        });
        Kernel::swap(NavigationRegistryInterface::class, $registry);

        $_SERVER['REQUEST_URI'] = '/nav-active';

        InertiaSharedProps::register();
        $payload = (InertiaManager::getShared()['navigation'])();

        self::assertSame('audience.segments.index', $captured);
        self::assertSame('audience.segments.index', $payload['activeKey']);
        self::assertSame('audience', $payload['tree'][0]['key']);
        self::assertSame([], $payload['footer']);
    }

    #[Test]
    public function buildNavigationYieldsEmptyActiveRouteWhenContextIsNull(): void
    {
        $this->injectKernel($this->routerWith(new RouteCollection(), null));

        $captured = 'sentinel';
        $registry = $this->registry(static function (string $route) use (&$captured): NavigationTree {
            $captured = $route;

            return new NavigationTree([], $route);
        });
        Kernel::swap(NavigationRegistryInterface::class, $registry);

        InertiaSharedProps::buildNavigation();

        // Null RequestContext short-circuits resolveCurrentRoute() to ''.
        self::assertSame('', $captured);
    }

    #[Test]
    public function buildNavigationYieldsEmptyActiveRouteWhenNoRouteMatches(): void
    {
        // Empty collection: UrlMatcher throws ResourceNotFoundException.
        $this->injectKernel($this->routerWith(new RouteCollection(), new RequestContext()));

        $captured = 'sentinel';
        $registry = $this->registry(static function (string $route) use (&$captured): NavigationTree {
            $captured = $route;

            return new NavigationTree([], $route);
        });
        Kernel::swap(NavigationRegistryInterface::class, $registry);

        $_SERVER['REQUEST_URI'] = '/does-not-match-any-route';

        InertiaSharedProps::buildNavigation();

        self::assertSame('', $captured);
    }

    #[Test]
    public function buildNavigationYieldsEmptyActiveRouteOnGenericThrowable(): void
    {
        // Router null on a booted kernel: Kernel::routing() throws RuntimeException,
        // caught by the generic Throwable arm of resolveCurrentRoute().
        $this->injectKernel(null);

        $captured = 'sentinel';
        $registry = $this->registry(static function (string $route) use (&$captured): NavigationTree {
            $captured = $route;

            return new NavigationTree([], $route);
        });
        Kernel::swap(NavigationRegistryInterface::class, $registry);

        InertiaSharedProps::buildNavigation();

        self::assertSame('', $captured);
    }

    #[Test]
    public function buildNavigationIsAnEmptyTreeWhenNoRegistryIsBound(): void
    {
        $this->injectKernel($this->routerWith(new RouteCollection(), new RequestContext()));
        $this->setKernelContainer(new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new class('No entry ' . $id) extends RuntimeException implements NotFoundExceptionInterface {};
            }

            public function has(string $id): bool
            {
                return false;
            }
        });

        InertiaSharedProps::register();

        self::assertSame(
            ['tree' => [], 'activeKey' => '', 'footer' => []],
            (InertiaManager::getShared()['navigation'])(),
        );
    }

    #[Test]
    public function buildNavigationStillFailsWhenTheBoundRegistryCannotBeBuilt(): void
    {
        $this->injectKernel($this->routerWith(new RouteCollection(), new RequestContext()));
        $this->setKernelContainer(new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new class('Broken ' . $id) extends RuntimeException implements ContainerExceptionInterface {};
            }

            public function has(string $id): bool
            {
                return true;
            }
        });

        $this->expectException(RuntimeException::class);

        InertiaSharedProps::buildNavigation();
    }

    #[Test]
    public function buildNavigationStillFailsWhenTheBoundRegistryMissesADependency(): void
    {
        $this->injectKernel($this->routerWith(new RouteCollection(), new RequestContext()));
        // The registry is bound, but building it hits a missing service: the
        // container reports that as "not found" too, and it must not be read
        // as "no registry".
        $this->setKernelContainer(new class implements ContainerInterface {
            public function get(string $id): mixed
            {
                throw new class('Missing dependency of ' . $id) extends RuntimeException implements NotFoundExceptionInterface {};
            }

            public function has(string $id): bool
            {
                return true;
            }
        });

        $this->expectException(RuntimeException::class);

        InertiaSharedProps::buildNavigation();
    }

    // --------------------------------------------------------------------- //
    // auth closure + buildAuth()                                            //
    // --------------------------------------------------------------------- //

    #[Test]
    public function authClosureBuildsUserWithCapabilitiesAndAvatar(): void
    {
        $GLOBALS['USER'] = (object) ['id' => '42', 'email' => 'user@moodle.test'];
        $GLOBALS['PAGE'] = new stdClass();
        $GLOBALS['__middag_test_has_capability'] = true;
        $GLOBALS['__middag_test_fullname'] = 'Ada Lovelace';
        $GLOBALS['__middag_test_avatar_url'] = 'https://moodle.test/u/ada.png';

        InertiaSharedProps::register();
        $auth = (InertiaManager::getShared()['auth'])();

        self::assertSame('42', $auth['id']);
        self::assertSame('Ada Lovelace', $auth['name']);
        self::assertSame('user@moodle.test', $auth['email']);
        self::assertSame('https://moodle.test/u/ada.png', $auth['avatarUrl']);
        self::assertSame(
            ['local/example:manage', 'local/example:moderate', 'local/example:view'],
            $auth['capabilities'],
        );
    }

    #[Test]
    public function authClosureOmitsAvatarAndEmailWhenUnavailable(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 7];
        $GLOBALS['PAGE'] = new stdClass();
        $GLOBALS['__middag_test_has_capability'] = false;
        $GLOBALS['__middag_test_user_picture_throw'] = true;

        InertiaSharedProps::register();
        $auth = (InertiaManager::getShared()['auth'])();

        self::assertSame('7', $auth['id']);
        self::assertArrayNotHasKey('email', $auth);
        self::assertArrayNotHasKey('avatarUrl', $auth);
        self::assertArrayNotHasKey('logoutUrl', $auth);
        self::assertSame([], $auth['capabilities']);
    }

    #[Test]
    public function authClosureSkipsACapabilityTheHostDoesNotDefine(): void
    {
        $GLOBALS['USER'] = (object) ['id' => 7];
        $GLOBALS['PAGE'] = new stdClass();
        $GLOBALS['__middag_test_has_capability'] = true;
        $GLOBALS['__middag_test_undefined_capabilities'] = ['local/example:moderate'];
        $GLOBALS['__middag_test_capabilities_asked'] = [];
        $GLOBALS['__middag_test_capability_info_showdebug'] = [];
        $GLOBALS['__middag_test_debugging'] = [];

        InertiaSharedProps::register();
        $auth = (InertiaManager::getShared()['auth'])();

        self::assertSame(['local/example:manage', 'local/example:view'], $auth['capabilities']);
        // has_capability() is never asked about the undefined capability, so
        // Moodle has no "capability not found" debugging notice to emit.
        self::assertSame(['local/example:manage', 'local/example:view'], $GLOBALS['__middag_test_capabilities_asked']);
        self::assertSame([], $GLOBALS['__middag_test_debugging']);
        // The lookup is asked not to report a deprecated capability itself.
        self::assertSame([false, false, false], $GLOBALS['__middag_test_capability_info_showdebug']);
    }

    // --------------------------------------------------------------------- //
    // theme closure + buildTheme()                                          //
    // --------------------------------------------------------------------- //

    #[Test]
    public function themeClosureEmitsOnlyAppearanceAndStrings(): void
    {
        InertiaSharedProps::register();
        $theme = (InertiaManager::getShared()['theme'])();

        // No appearance preference: the key is omitted, strings is an empty object.
        self::assertSame(['strings'], array_keys($theme));
        self::assertEquals(new stdClass(), $theme['strings']);
    }

    #[Test]
    public function themeClosureIgnoresMoodleBrandColorSettings(): void
    {
        $GLOBALS['__middag_test_config'] = ['mdglib_core_inherit_theme_colors' => '1'];
        $GLOBALS['PAGE'] = (object) [
            'theme' => (object) ['settings' => (object) ['brandcolor' => '#0f6cbf']],
        ];

        InertiaSharedProps::register();
        $theme = (InertiaManager::getShared()['theme'])();

        self::assertArrayNotHasKey('brandColor', $theme);
        self::assertArrayNotHasKey('inherit', $theme);
    }

    // --------------------------------------------------------------------- //
    // scope closure + buildScope()                                          //
    // --------------------------------------------------------------------- //

    #[Test]
    public function scopeClosureReturnsAnEmptyObject(): void
    {
        InertiaSharedProps::register();
        $scope = (InertiaManager::getShared()['scope'])();

        self::assertEquals(new stdClass(), $scope);
    }

    // --------------------------------------------------------------------- //
    // flash closure + buildFlash()                                          //
    // --------------------------------------------------------------------- //

    #[Test]
    public function flashClosureReturnsNullWhenFrameworkFlashBagIsEmpty(): void
    {
        $GLOBALS['SESSION'] = new stdClass();

        InertiaSharedProps::register();

        self::assertNull((InertiaManager::getShared()['flash'])());
    }

    #[Test]
    public function flashClosureIgnoresLegacySessionFlashKeys(): void
    {
        $legacy = [
            'middag_flash_success' => 'ok',
            'middag_flash_error' => 'bad',
            'middag_flash_info' => 'fyi',
            'middag_flash_warning' => 'careful',
        ];
        $GLOBALS['SESSION'] = (object) $legacy;

        InertiaSharedProps::register();

        self::assertNull((InertiaManager::getShared()['flash'])());
        foreach ($legacy as $key => $value) {
            self::assertSame($value, $GLOBALS['SESSION']->{$key}, $key . ' must stay untouched');
        }
    }

    #[Test]
    public function flashClosureReturnsOnlyFrameworkFlashBagMessages(): void
    {
        $GLOBALS['SESSION'] = (object) ['middag_flash_success' => 'legacy'];
        $bag = new FlashBag(new ArraySession());
        $bag->add('success', 'Saved.');
        $this->injectContainer($bag);

        InertiaSharedProps::register();

        self::assertSame(['success' => ['Saved.']], (InertiaManager::getShared()['flash'])());
        self::assertSame('legacy', $GLOBALS['SESSION']->middag_flash_success);
    }

    #[Test]
    public function flashClosureKeepsOnlyNonBlankStringsAndDropsEmptyLevels(): void
    {
        $bag = new FlashBag(new ArraySession());
        $bag->add('error', ['A', '', 3, 'B']);
        $bag->add('info', []);
        $bag->add('warning', '');
        $this->injectContainer($bag);

        InertiaSharedProps::register();

        self::assertSame(['error' => ['A', 'B']], (InertiaManager::getShared()['flash'])());
    }

    #[Test]
    public function everySharedPropKeyIsAKeyOfTheUiSharedPropsSchema(): void
    {
        InertiaSharedProps::register();

        $schema = SharedProps::jsonSchema();
        $pattern = '/' . str_replace('/', '\/', $schema['propertyNames']['pattern']) . '/';

        foreach (array_keys(InertiaManager::getShared()) as $key) {
            self::assertMatchesRegularExpression($pattern, (string) $key, sprintf('shared prop "%s" breaks the ui key pattern', $key));
            self::assertArrayHasKey($key, $schema['properties'], sprintf('shared prop "%s" is not a ui SharedProps property', $key));
        }
    }

    // --------------------------------------------------------------------- //
    // errors closure + buildErrors()                                        //
    // --------------------------------------------------------------------- //

    #[Test]
    public function errorsClosureReturnsAnEmptyObjectWhenThereAreNoErrors(): void
    {
        InertiaSharedProps::register();

        self::assertEquals(new stdClass(), (InertiaManager::getShared()['errors'])());
    }

    #[Test]
    public function errorsClosureReturnsTheFieldMapFromTheFlashBag(): void
    {
        $bag = new FlashBag(new ArraySession());
        $bag->setErrors(new FormErrors(['email' => 'Invalid.']));
        $this->injectContainer($bag);

        InertiaSharedProps::register();

        self::assertSame('{"email":"Invalid."}', json_encode((InertiaManager::getShared()['errors'])()));
    }

    #[Test]
    public function errorsClosureCarriesStructuredFieldMessagesFromTheSession(): void
    {
        $bag = new FlashBag(new ArraySession());
        $bag->setErrors(new FormErrors([
            'email' => new FieldMessage('Not a valid email.', 'validation.email', 'validators'),
            'tags' => ['Too many tags.', new FieldMessage('Tags must be unique.', 'validation.unique', 'validators', ['limit' => 3])],
        ]));
        $this->injectContainer($bag);

        InertiaSharedProps::register();

        self::assertSame(
            '{"email":{"message":"Not a valid email.","key":"validation.email","domain":"validators"},'
            . '"tags":["Too many tags.",{"message":"Tags must be unique.","key":"validation.unique","domain":"validators","params":{"limit":3}}]}',
            json_encode((InertiaManager::getShared()['errors'])()),
        );
    }

    #[Test]
    public function errorsClosureNestsTheFieldMapUnderTheErrorBag(): void
    {
        $bag = new FlashBag(new ArraySession());
        $bag->setErrors(new FormErrors(['email' => 'Invalid.']), 'login');
        $this->injectContainer($bag);

        InertiaSharedProps::register();

        self::assertSame('{"login":{"email":"Invalid."}}', json_encode((InertiaManager::getShared()['errors'])()));
    }

    #[Test]
    public function errorsAreReadOnlyOnce(): void
    {
        $bag = new FlashBag(new ArraySession());
        $bag->setErrors(new FormErrors(['email' => 'Invalid.']));
        $this->injectContainer($bag);

        InertiaSharedProps::register();
        (InertiaManager::getShared()['errors'])();

        self::assertEquals(new stdClass(), (InertiaManager::getShared()['errors'])());
    }

    // --------------------------------------------------------------------- //
    // Helpers                                                               //
    // --------------------------------------------------------------------- //

    /**
     * Inject a pre-booted Kernel whose container resolves only the given FlashBag.
     */
    private function injectContainer(FlashBag $bag): void
    {
        $container = new readonly class($bag) implements ContainerInterface {
            public function __construct(private FlashBag $bag) {}

            public function has(string $id): bool
            {
                return FlashBag::class === $id;
            }

            public function get(string $id): FlashBag
            {
                return $this->bag;
            }
        };

        $reflection = new ReflectionClass(Kernel::class);
        $kernel = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('booted')->setValue($kernel, true);
        $kernel->setInternalContainer($container);
        $reflection->getProperty('instance')->setValue(null, $kernel);
    }

    /**
     * Replace the container of the injected kernel.
     */
    private function setKernelContainer(ContainerInterface $container): void
    {
        (new ReflectionClass(Kernel::class))->getProperty('container')->setValue(
            (new ReflectionClass(Kernel::class))->getStaticPropertyValue('instance'),
            $container,
        );
    }

    /**
     * Inject a pre-booted Kernel singleton with an optional router, bypassing a
     * real boot (mirrors the kernel test recipe).
     */
    private function injectKernel(?RouterInterface $router): void
    {
        $reflection = new ReflectionClass(Kernel::class);
        $kernel = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('booted')->setValue($kernel, true);

        if ($router instanceof RouterInterface) {
            $reflection->getProperty('router')->setValue($kernel, $router);
        }

        $reflection->getProperty('instance')->setValue(null, $kernel);
    }

    /**
     * A RouterInterface stand-in exposing the given routes and (nullable) context.
     */
    private function routerWith(RouteCollection $routes, ?RequestContext $context): RouterInterface
    {
        return new readonly class($routes, $context) implements RouterInterface {
            public function __construct(
                private RouteCollection $routes,
                private ?RequestContext $context,
            ) {}

            public function initializeContext(): void {}

            public function getRoutes(): RouteCollection
            {
                return $this->routes;
            }

            public function getContext(): ?RequestContext
            {
                return $this->context;
            }

            public function registerDefaultRoutes(): void {}

            public function scanAnnotations(ContainerInterface $container, ?string $specificClass = null): void {}

            public function register(string $name, string $path, string $controller, string $method, array $requirements = [], array $methods = []): void {}

            public function generateUrl(string $route, array $parameters = [], int $referenceType = 1): string
            {
                return '';
            }
        };
    }

    /**
     * A NavigationRegistryInterface whose build() delegates to the given callback;
     * every registration method returns $this (fluent, unused here).
     */
    private function registry(Closure $build): NavigationRegistryInterface
    {
        return new readonly class($build) implements NavigationRegistryInterface {
            public function __construct(private Closure $build) {}

            public function group(
                string $key,
                string|Translatable $label,
                ?string $icon = null,
                int $weight = 50,
                ?string $entityType = null,
                ?Emphasis $badgeEmphasis = null,
                ?Tone $tone = null,
            ): static {
                return $this;
            }

            public function section(
                string $key,
                string|Translatable $label,
                ?string $icon = null,
                int $weight = 50,
                ?string $entityType = null,
                ?Emphasis $badgeEmphasis = null,
                ?Tone $tone = null,
            ): static {
                return $this;
            }

            public function item(
                string $key,
                string|Translatable $label,
                ?string $route,
                array $routeParams = [],
                ?string $icon = null,
                int $weight = 50,
                ?string $entityType = null,
                ?Emphasis $badgeEmphasis = null,
                ?Tone $tone = null,
                ?string $target = null,
                ?string $href = null,
            ): static {
                return $this;
            }

            public function capability(string $nodeKey, string $capability): static
            {
                return $this;
            }

            public function collapsible(string $groupKey, bool $defaultOpen = false): static
            {
                return $this;
            }

            public function drilldown(string $nodeKey): static
            {
                return $this;
            }

            public function badge(string $nodeKey, Closure $resolver): static
            {
                return $this;
            }

            public function build(string $activeRoute): NavigationTree
            {
                return ($this->build)($activeRoute);
            }
        };
    }

    /**
     * Reset every static seam this test touches so no state leaks between tests
     * or into sibling suites (the suite runs failOnRisky/failOnWarning).
     */
    private function resetKernelWorld(): void
    {
        Kernel::shutdown();

        $factory = new ReflectionClass(ContainerFactory::class);
        $factory->setStaticPropertyValue('container', null);
        $factory->setStaticPropertyValue('builder', null);
        $factory->setStaticPropertyValue('resetCallbacks', []);

        InertiaManager::flush();
    }
}
