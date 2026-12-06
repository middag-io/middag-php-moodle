<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use LogicException;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The composition root shared by the two fixture plugins of the integration
 * suite, in the build order of the library (the same order a product root
 * follows).
 *
 * The plugins differ only by their component, their failure table, their MUC
 * area and their capability map. Besides what a product publishes, the
 * fixture tags the per-product services the integration tests compare across
 * the two products, so a test reads them through Kernel::get().
 */
final class FixtureComposition
{
    /** Domain capability key both fixtures declare, each mapped to its own Moodle capability. */
    public const string VIEW_KEY = 'fixture:view';

    /** MUC area of each fixture (db/caches.php), behind its cache.app service. */
    public const string CACHE_AREA = 'app';

    /** Per-product services the tests read from outside the container. */
    public const array EXPOSED = [
        HttpKernelFactory::ACCESS_GATE_ID,
        HttpKernelFactory::SESSION_ID,
        MoodleAuthenticator::class,
        CsrfTokenVerifierInterface::class,
        CapabilityCheckerInterface::class,
        MoodleCapabilityMap::class,
        HostComponentContextInterface::class,
        HttpClientInterface::class,
        'cache.app',
    ];

    /**
     * The container of a fixture product: the dump on a warm boot, else built,
     * compiled and dumped, then the router and its routes handed in.
     *
     * @param list<class-string> $hookFacades the product's hook facades
     * @param list<class-string> $controllers controllers whose routes are loaded
     * @param list<string>       $exclude     discovery exclusions under classes/
     */
    public static function build(
        RouterInterface $router,
        string $component,
        string $root,
        array $hookFacades,
        array $controllers,
        array $exclude,
    ): ContainerInterface {
        $cache = new MoodleContainerCache($component, Environment::getEnvironment(), MoodleContainerCache::debug());
        $container = $cache->load();

        if (!$container instanceof ContainerInterface) {
            $builder = self::definitions($component, $root, $hookFacades, $exclude);
            $builder->compile();
            $cache->dump($builder);
            $container = $builder;
        }

        if (!$container instanceof SymfonyContainerInterface) {
            throw new LogicException('The container of ' . $component . ' cannot take synthetic services.');
        }

        $container->set(RouterInterface::class, $router);

        foreach ($controllers as $controller) {
            $router->scanAnnotations($container, $controller);
        }

        $container->set(RouteCollection::class, $router->getRoutes());

        return $container;
    }

    /**
     * @param list<class-string> $hookFacades
     * @param list<string>       $exclude
     */
    public static function definitions(string $component, string $root, array $hookFacades, array $exclude): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setResourceTracking(false);

        $builder->register(RouterInterface::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register(RouteCollection::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        $facades = FrameworkDefaults::register($builder, $hookFacades, false);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)
            ->setArguments([[self::VIEW_KEY => self::capability($component)]]);

        (new MoodleBootstrap($component, failureTable: $component . '_failed'))->configure($builder);

        $builder->register('cache.app', MoodleMucAdapter::class)
            ->setArguments([$component, self::CACHE_AREA]);

        $facades = [
            ...$facades,
            ...ServiceDiscovery::register($builder, $root, $component, [...ServiceDiscovery::DEFAULT_EXCLUDE, ...$exclude], sourceDirectory: 'classes'),
        ];

        KernelPasses::register($builder, $facades);

        foreach (self::EXPOSED as $id) {
            $builder->findDefinition($id)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }

        return $builder;
    }

    /**
     * The Moodle capability a fixture maps its view key to: `local_x` gives `local/x:view`.
     */
    public static function capability(string $component): string
    {
        return preg_replace('/_/', '/', $component, 1) . ':view';
    }
}
