<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use Closure;
use Composer\Autoload\ClassLoader;
use local_cases\task\queue_task;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\Contract\BootFailurePolicyInterface;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\Module\ModuleLoader;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Cases\Host\App\src\Ports;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The composition root of the test plugin, in the order that the library asks
 * of any plugin. What it adds is the application of one set of cases, written
 * once in test/libraries/php and used with and without a host.
 *
 * The options are the ones of the standalone application. The ones that Moodle
 * answers by itself, such as the database and the server of the mail, do not
 * enter: each program says in its set what that changes.
 */
final class Composition
{
    /** The permissions of the cases, and the ones of Moodle that they are. */
    public const array CAPABILITIES = [
        'cases:view' => 'local/cases:view',
        'cases:write' => 'local/cases:write',
        'contract.read' => 'local/cases:contractread',
        'contract.write' => 'local/cases:contractwrite',
        'audit.read' => 'local/cases:auditread',
    ];

    /** @var null|Closure(ContainerBuilder, string): void what a set binds in another way, as its own plugin would */
    public static ?Closure $adjust = null;

    /** How many times this process built an application. */
    public static int $builds = 0;

    /** @param array<string, mixed> $options */
    public static function build(RouterInterface $router, string $projectDir, array $options): ContainerInterface
    {
        ++self::$builds;
        self::autoload($projectDir);

        if ($options['prepared'] ?? false) {
            return self::prepared($router, $projectDir, $options);
        }

        $builder = self::definitions($projectDir, $options);
        $builder->compile();
        $builder->set(RouterInterface::class, $router);

        if (($options['failurePolicy'] ?? null) instanceof BootFailurePolicyInterface) {
            $builder->set(BootFailurePolicyInterface::class, $options['failurePolicy']);
        }

        if (($options['logger'] ?? null) instanceof LoggerInterface) {
            $builder->set('cases.logger', $options['logger']);
        }

        if (self::writesItsPage($options)) {
            $builder->set(InertiaConfiguration::class, $options['inertia']);
        }

        foreach ($builder->findTaggedServiceIds('cases.controller') as $class => $tags) {
            $router->scanAnnotations($builder, $class);
        }

        $builder->set(RouteCollection::class, $router->getRoutes());

        return $builder;
    }

    /** @param array<string, mixed> $options */
    public static function definitions(string $projectDir, array $options): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setResourceTracking(false);
        $builder->setParameter('kernel.environment', $options['environment'] ?? 'prod');

        if (isset($options['version'])) {
            $builder->setParameter(LogTrace::VERSION_PARAMETER, $options['version']);
        }

        foreach ([RouterInterface::class, RouteCollection::class] as $given) {
            $builder->register($given)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        }

        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(...self::transports($options), delivery: $options['delivery'] ?? []));
        WorkerServices::register($builder);

        $facades = FrameworkDefaults::register($builder, [CaseHook::class], false);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([self::CAPABILITIES]);
        (new MoodleBootstrap(CaseKernel::COMPONENT, failureTable: 'local_cases_failed', facadeBase: CaseFacade::class))->configure($builder);
        $builder->getDefinition(MoodleAuthenticator::class)->setArgument('$acceptedTokenServices', ['cases_api']);
        // By itself the library carries nobody with a work: the plugin says that Moodle knows who it is.
        $builder->register(UserContextResolverInterface::class, MoodleUserContext::class);

        if (($options['logger'] ?? null) instanceof LoggerInterface) {
            // As a plugin that has a log of its own: bound after the defaults of the library.
            $builder->register('cases.logger')->setSynthetic(true)->setPublic(true);
            $builder->register(LoggerInterface::class, PluginLogger::class)->setArguments([new Reference('cases.logger')])->setPublic(true);
        }

        $builder->register('cache.app', MoodleMucAdapter::class)->setArguments([CaseKernel::COMPONENT, 'app']);

        $facades = [...$facades, ...self::discover($builder, $projectDir)];

        if (!$builder->hasDefinition(Ports::class)) {
            // For the scripts of the plugin, in every set.
            $builder->register(Ports::class, Ports::class)->setAutowired(true)->setPublic(true);
        }

        // The order of the modules, and what each one needs, are checked by the list of the framework.
        (new ModuleLoader($options['modules'] ?? []))->applyTo($builder);

        if (($options['failurePolicy'] ?? null) instanceof BootFailurePolicyInterface) {
            $builder->register(BootFailurePolicyInterface::class)->setSynthetic(true)->setPublic(true);
        }

        if (self::$adjust instanceof Closure) {
            (self::$adjust)($builder, $projectDir);
        }

        if (($options['inertia'] ?? null)?->version !== null) {
            // In Moodle the version of the pages is the one of the file that the plugin built.
            $build = $GLOBALS['CFG']->dirroot . '/local/cases/amd/build';
            if (!is_dir($build)) {
                mkdir($build, 0o777, true);
            }
            file_put_contents("{$build}/inertia_app.min.js", $options['inertia']->version);
        }

        if (self::writesItsPage($options)) {
            $builder->register(InertiaConfiguration::class)->setSynthetic(true)->setPublic(true);
        }

        // What a test reads by its name.
        $builder->getDefinition(ConfigResolverInterface::class)->setPublic(true);
        KernelPasses::register($builder, $facades);

        return $builder;
    }

    /**
     * As a plugin in production: what one start compiled stays on the disk for the next ones.
     *
     * @param array<string, mixed> $options
     */
    private static function prepared(RouterInterface $router, string $projectDir, array $options): ContainerInterface
    {
        $environment = $options['environment'] ?? Environment::getEnvironment();
        $cache = new MoodleContainerCache(CaseKernel::COMPONENT, $environment, MoodleContainerCache::debug(), $options['version'] ?? null, $projectDir);
        $container = $cache->load();

        if (!$container instanceof ContainerInterface) {
            $container = self::definitions($projectDir, ['environment' => $environment] + $options);
            $container->setParameter('cases.controllers', array_keys($container->findTaggedServiceIds('cases.controller')));
            $container->compile();
            $cache->dump($container);
        }
        $container->set(RouterInterface::class, $router);

        foreach ($container->getParameter('cases.controllers') as $class) {
            $router->scanAnnotations($container, $class);
        }
        $container->set(RouteCollection::class, $router->getRoutes());

        return $container;
    }

    /**
     * A plugin that writes the page of a first visit itself binds its own configuration.
     *
     * @param array<string, mixed> $options
     */
    private static function writesItsPage(array $options): bool
    {
        return ($options['inertia'] ?? null)?->htmlBootstrap !== null;
    }

    /** What a case wrote in its folder is not known by the loader of another process. */
    private static function autoload(string $projectDir): void
    {
        $composer = json_decode((string) file_get_contents($projectDir . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

        foreach ($composer['autoload']['psr-4'] as $namespace => $folder) {
            foreach (ClassLoader::getRegisteredLoaders() as $loader) {
                $loader->addPsr4($namespace, $projectDir . '/' . rtrim((string) $folder, '/'));
            }
        }
    }

    /** @return list<class-string> */
    private static function discover(ContainerBuilder $builder, string $projectDir): array
    {
        $composer = json_decode((string) file_get_contents($projectDir . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $facades = [];

        foreach ($composer['autoload']['psr-4'] as $namespace => $folder) {
            $facades = ServiceDiscovery::register($builder, $projectDir, $namespace, sourceDirectory: rtrim((string) $folder, '/'));
        }

        foreach ($builder->getDefinitions() as $id => $definition) {
            if (is_subclass_of((string) $definition->getClass(), Command::class) && self::ofTheCases((string) $id)) {
                $definition->addTag('cases.command')->setPublic(true);
            }

            if ($id === Ports::class) {
                $definition->setPublic(true);
            }

            if (self::answers($definition)) {
                $definition->addTag('cases.controller')->setPublic(true);
            }
        }

        return $facades;
    }

    /** The applications of the framework, and the ones that are other ones in Moodle. */
    private static function ofTheCases(string $class): bool
    {
        return preg_match('/^Middag\\\(Framework|Moodle)\\\Tests\\\Cases\\\/', $class) === 1;
    }

    private static function answers(Definition $definition): bool
    {
        $class = $definition->getClass();

        if ($class === null || !self::ofTheCases($class) || !class_exists($class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);
        $attributes = $reflection->getAttributes(Route::class);

        foreach ($reflection->getMethods() as $method) {
            $attributes = [...$attributes, ...$method->getAttributes(Route::class)];
        }

        return $attributes !== [];
    }

    /**
     * Every queue of an application is the one of Moodle, and what fails goes to
     * the table of the plugin. The waits stay the ones that the application says.
     *
     * @param array<string, mixed> $options
     *
     * @return array{transports: array<string, TransportOptions>, failureTransport: null|string}
     */
    private static function transports(array $options): array
    {
        if ($options['broken'] ?? false) {
            // A setting that is wrong: what fails goes to a queue that nobody declared.
            return ['transports' => [], 'failureTransport' => 'nowhere'];
        }
        $transports = [];

        foreach ($options['transports'] ?? [] as $name => $transport) {
            if ($name === ($options['failureTransport'] ?? null)) {
                continue;
            }
            $said = $transport instanceof TransportOptions ? $transport : new TransportOptions($transport);
            $transports[$name] = new TransportOptions("moodle-adhoc://{$name}", ['task' => queue_task::class], $said->serializer, $said->retryStrategy);
        }

        if ($transports === []) {
            return ['transports' => [], 'failureTransport' => null];
        }

        $transports[MoodleFailureTransport::NAME] = new TransportOptions('moodle-failed://default');

        return ['transports' => $transports, 'failureTransport' => MoodleFailureTransport::NAME];
    }
}
