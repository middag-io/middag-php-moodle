<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing;

use Middag\Framework\Http\Contract\RouteLoaderInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Routing\MoodleRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RequestContextAwareInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * The router stores the routes, owns the one routing context of the site and
 * generates URLs; it never answers a URL for a route it does not have.
 *
 * @internal
 */
#[CoversClass(MoodleRouter::class)]
final class MoodleRouterTest extends TestCase
{
    private mixed $savedCfg = null;

    protected function setUp(): void
    {
        $this->savedCfg = $GLOBALS['CFG'] ?? null;
        $GLOBALS['CFG'] = (object) ['wwwroot' => 'https://moodle.example:8443/moodle'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['CFG'] = $this->savedCfg;
    }

    #[Test]
    public function itIsTheRouterContractAndASymfonyUrlGeneratorWithAContext(): void
    {
        $router = new MoodleRouter('local_example');

        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertInstanceOf(UrlGeneratorInterface::class, $router);
        self::assertInstanceOf(RequestContextAwareInterface::class, $router);
        self::assertCount(0, $router->getRoutes());
    }

    #[Test]
    public function theContextIsTheWwwrootOfTheSiteAndNeverTheServerGlobals(): void
    {
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'forged.example';
        $_SERVER['SERVER_NAME'] = 'forged.example';

        $context = (new MoodleRouter('local_example'))->getContext();

        self::assertSame('https', $context->getScheme());
        self::assertSame('moodle.example', $context->getHost());
        self::assertSame(8443, $context->getHttpsPort());
        self::assertSame('/moodle/local/example/index.php', $context->getBaseUrl());

        unset($_SERVER['HTTPS'], $_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME']);
    }

    #[Test]
    public function anAbsoluteUrlCarriesTheWwwrootOrigin(): void
    {
        $router = new MoodleRouter('local_example');
        $router->register('orders', '/orders', 'Shop\OrderController', 'index');

        self::assertSame('/moodle/local/example/index.php/orders', $router->generateUrl('orders'));
        self::assertSame('https://moodle.example:8443/moodle/local/example/index.php/orders', $router->generateUrl('orders', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    #[Test]
    public function aRouteRegisteredWithoutMethodsAnswersAnyMethod(): void
    {
        $router = new MoodleRouter('local_example');
        $router->register('any', '/any', 'Shop\OrderController', 'index');
        $router->register('post', '/post', 'Shop\OrderController', 'store', methods: ['POST']);

        self::assertSame([], $router->getRoutes()->get('any')?->getMethods());
        self::assertSame(['POST'], $router->getRoutes()->get('post')?->getMethods());
        self::assertSame(['Shop\OrderController', 'index'], $router->getRoutes()->get('any')?->getDefault('_controller'));
    }

    #[Test]
    public function registeringAddsNoDefaultRouteAndNoGlobalRequirement(): void
    {
        $router = new MoodleRouter('local_example');
        $router->register('item', '/items/{id}', 'Shop\OrderController', 'show');

        self::assertSame(['item'], array_keys($router->getRoutes()->all()));
        self::assertSame([], $router->getRoutes()->get('item')?->getRequirements());
        self::assertFalse(method_exists($router, 'registerDefaultRoutes'));
        self::assertFalse(method_exists($router, 'initializeContext'));
    }

    #[Test]
    public function anUnknownRouteThrowsInsteadOfFallingBack(): void
    {
        $router = new MoodleRouter('local_example');

        $this->expectException(RouteNotFoundException::class);

        $router->generateUrl('nope');
    }

    #[Test]
    public function setContextReplacesTheContextTheUrlsAreGeneratedFrom(): void
    {
        $router = new MoodleRouter('local_example');
        $router->register('orders', '/orders', 'Shop\OrderController', 'index');
        $router->generateUrl('orders');

        $context = new RequestContext('/base', 'GET', 'other.example', 'https');
        $router->setContext($context);

        self::assertSame($context, $router->getContext());
        self::assertSame('/base/orders', $router->generateUrl('orders'));
    }

    #[Test]
    public function scanningGoesToTheLoaderWithTheContainerAndTheClass(): void
    {
        $loader = new class implements RouteLoaderInterface {
            /** @var list<array{0: RouteCollection, 1: ContainerInterface, 2: ?string}> */
            public array $calls = [];

            public function loadRoutes(RouteCollection $collection, ContainerInterface $container, ?string $className): void
            {
                $this->calls[] = [$collection, $container, $className];
            }
        };
        $router = new MoodleRouter('local_example', $loader);
        $container = new ContainerBuilder();

        $router->scanAnnotations($container, 'Shop\OrderController');

        self::assertCount(1, $loader->calls);
        self::assertSame($router->getRoutes(), $loader->calls[0][0]);
        self::assertSame($container, $loader->calls[0][1]);
        self::assertSame('Shop\OrderController', $loader->calls[0][2]);
    }
}
