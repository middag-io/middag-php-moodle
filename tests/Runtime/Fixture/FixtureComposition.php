<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Closure;
use LogicException;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Psr\Container\ContainerInterface;
use ReflectionMethod;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Symfony\Contracts\Service\ServiceSubscriberInterface;

/**
 * The composition root of the fixture plugins, in the shape a consumer
 * writes: synthetic router, framework defaults, the Moodle bootstrap, the
 * plugin's services with their host entries, KernelPasses last, compile.
 *
 * A test may replace the builder of a plugin or give it modules.
 */
final class FixtureComposition
{
    /** @var array<class-string, Closure(RouterInterface): ContainerInterface> */
    public static array $builders = [];

    /** @var array<class-string, list<ModuleInterface>> */
    public static array $modules = [];

    /** @var array<class-string, int> */
    public static array $builds = [];

    /** @var list<string> */
    public static array $events = [];

    public static function reset(): void
    {
        self::$builders = [];
        self::$modules = [];
        self::$builds = [];
        self::$events = [];
    }

    /**
     * @param class-string $kernel
     */
    public static function builderFor(string $kernel, string $component): Closure
    {
        return static function (RouterInterface $router) use ($kernel, $component): ContainerInterface {
            self::$builds[$kernel] = (self::$builds[$kernel] ?? 0) + 1;
            self::$events[] = 'build';

            if (isset(self::$builders[$kernel])) {
                return (self::$builders[$kernel])($router);
            }

            $builder = self::compile($component, facadeBase: (new ReflectionMethod($kernel, 'facadeBase'))->invoke(null));
            $builder->set(RouterInterface::class, $router);

            return $builder;
        };
    }

    /**
     * @param class-string $kernel
     *
     * @return list<ModuleInterface>
     */
    public static function modulesFor(string $kernel): array
    {
        return self::$modules[$kernel] ?? [];
    }

    /**
     * The next start of the plugin reads its container from the disk.
     *
     * @param class-string                         $kernel
     * @param null|Closure(ContainerBuilder): void $extra
     */
    public static function startFromTheDump(string $kernel, string $component, string $directory, ?Closure $extra = null): void
    {
        $cache = new MoodleContainerCache($component, 'prod', false, '2026010100', $directory);
        $cache->dump(self::compile($component, $extra));

        self::$builders[$kernel] = static function (RouterInterface $router) use ($cache): ContainerInterface {
            $container = $cache->load();

            if (!$container instanceof SymfonyContainerInterface) {
                throw new LogicException('There is no dump.');
            }

            $container->set(RouterInterface::class, $router);

            return $container;
        };
    }

    /**
     * The compiled builder of a fixture plugin.
     *
     * @param null|Closure(ContainerBuilder): void $extra      registrations before KernelPasses
     * @param null|class-string                    $facadeBase the facade base of the kernel the build is for, by default the fixture plugin's
     */
    public static function compile(string $component, ?Closure $extra = null, ?string $facadeBase = null): ContainerBuilder
    {
        // The facade base of the fixture plugin the component names.
        $facadeBase ??= $component === 'local_pluginb' ? PluginBFacade::class : PluginAFacade::class;
        $builder = new ContainerBuilder();
        $builder->register(RouterInterface::class)->setSynthetic(true);
        // As the service discovery does: a controller is a service subscriber.
        $builder->registerForAutoconfiguration(ServiceSubscriberInterface::class)->addTag('container.service_subscriber');

        // A plugin has its own facade base: the default slot hands it no HookFacade.
        $greeter = $facadeBase === PluginBFacade::class ? PluginBGreeterFacade::class : PluginAGreeterFacade::class;
        $facades = FrameworkDefaults::register($builder, [$greeter], false);
        // The plugin's capability map comes before the bootstrap; a fixture
        // plugin maps nothing, so every capability is denied.
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([[]]);
        $bootstrap = new MoodleBootstrap($component, $component . '_failed', facadeBase: $facadeBase);
        $bootstrap->configure($builder);
        // A fixture plugin has no vendor directory of its own: its guard results are not logged.
        $builder->register(LibraryVersionNoticeInterface::class, SeenLibraryVersionNotice::class);

        $builder->register(FixtureGreeter::class, FixtureGreeter::class)
            ->setArguments([$component])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register('fixture.private', stdClass::class);

        if ($extra instanceof Closure) {
            $extra($builder);
        }

        KernelPasses::register($builder, [...$facades, $greeter]);
        $builder->compile();

        return $builder;
    }
}
