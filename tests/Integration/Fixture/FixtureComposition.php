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
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The composition root shared by the two fixture plugins of the integration
 * suite, in the build order of the library (the same order a plugin root
 * follows).
 *
 * The plugins differ only by their component, their failure table, their MUC
 * area, their capability map and the external service whose tokens they
 * accept. Besides what a plugin publishes, the fixture tags the per-plugin
 * services the integration tests compare across the two plugins, so a test
 * reads them through Kernel::get().
 */
final class FixtureComposition
{
    /** Domain capability key both fixtures declare, each mapped to its own Moodle capability. */
    public const string VIEW_KEY = 'fixture:view';

    /** MUC area of each fixture (db/caches.php), behind its cache.app service. */
    public const string CACHE_AREA = 'app';

    /** Per-plugin services the tests read from outside the container. */
    public const array EXPOSED = [
        HttpKernelFactory::ACCESS_GATE_ID,
        HttpKernelFactory::SESSION_ID,
        MoodleAuthenticator::class,
        CsrfTokenVerifierInterface::class,
        CapabilityCheckerInterface::class,
        MoodleCapabilityMap::class,
        HostComponentContextInterface::class,
        HttpClientInterface::class,
        MailerInterface::class,
        MessageBusInterface::class,
        'messenger.transport.async',
        'messenger.transport.' . MoodleFailureTransport::NAME,
        WorkerServices::FACTORY_ID,
        'cache.app',
    ];

    /**
     * The container of a fixture plugin: the dump on a warm boot, else built,
     * compiled and dumped, then the router and its routes handed in.
     *
     * @param list<class-string> $hookFacades the plugin's hook facades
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
        string $taskClass,
    ): ContainerInterface {
        if (is_file(self::brokenFlag($component))) {
            throw new RuntimeException('The boot of ' . $component . ' is broken on purpose by an integration test.');
        }

        $cache = new MoodleContainerCache($component, Environment::getEnvironment(), MoodleContainerCache::debug());
        $container = $cache->load();

        if (!$container instanceof ContainerInterface) {
            $builder = self::definitions($component, $root, $hookFacades, $exclude, $taskClass);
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
    public static function definitions(string $component, string $root, array $hookFacades, array $exclude, string $taskClass): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setResourceTracking(false);

        $builder->register(RouterInterface::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register(RouteCollection::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // Messenger: the adhoc transport of the plugin, run by its task
        // class under Moodle's cron, and the failure transport over its table.
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(
            transports: [
                'async' => new TransportOptions(dsn: 'moodle-adhoc://async', options: ['task' => $taskClass], retryStrategy: ['max_retries' => 1, 'delay' => 0, 'multiplier' => 1, 'jitter' => 0.0]),
                MoodleFailureTransport::NAME => new TransportOptions(dsn: 'moodle-failed://default'),
            ],
            failureTransport: MoodleFailureTransport::NAME,
            routing: [FixtureCommand::class => ['async'], FixtureRecurringCommand::class => ['async']],
        ));
        WorkerServices::register($builder);
        $builder->register(FixtureCommandHandler::class, FixtureCommandHandler::class)
            ->setArguments([$component])
            ->addTag('messenger.message_handler');
        $builder->register(FixtureRecurringCommandHandler::class, FixtureRecurringCommandHandler::class)
            ->setArguments([$component])
            ->addTag('messenger.message_handler');
        $builder->register(FixtureRecurringCommand::class, FixtureRecurringCommand::class)->setAutoconfigured(true);

        $facades = FrameworkDefaults::register($builder, $hookFacades, false);
        $builder->register(FixtureFileForm::class, FixtureFileForm::class)->setAutowired(true)->setAutoconfigured(true);
        $builder->register(FixtureChoiceForm::class, FixtureChoiceForm::class)->setAutowired(true)->setAutoconfigured(true);
        $builder->register(FixtureEveryFieldForm::class, FixtureEveryFieldForm::class)->setAutowired(true)->setAutoconfigured(true);
        $builder->register(FixtureConditionForm::class, FixtureConditionForm::class)->setAutowired(true)->setAutoconfigured(true);
        $builder->register(FixtureStudentSource::class, FixtureStudentSource::class);
        $builder->register(EntitySourceRegistry::class, EntitySourceRegistry::class)
            ->addMethodCall('register', ['fixture/students', new Reference(FixtureStudentSource::class)]);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)
            ->setArguments([[self::VIEW_KEY => self::capability($component)]]);

        $bootstrap = new MoodleBootstrap($component, failureTable: $component . '_failed', facadeBase: AbstractFacade::slotOf($hookFacades[0]));
        $bootstrap->configure($builder);

        // The plugin exposes its API to the tokens of its own service only
        // (db/services.php), on its cookieless entry api.php.
        $builder->getDefinition(MoodleAuthenticator::class)
            ->setArgument('$acceptedTokenServices', [self::tokenService($component)]);

        $builder->register(PrivacyRepositoryInterface::class, FixturePrivacyRepository::class)
            ->setArguments([$component])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        $builder->register('cache.app', MoodleMucAdapter::class)
            ->setArguments([$component, self::CACHE_AREA]);

        $facades = [
            ...$facades,
            ...ServiceDiscovery::register($builder, $root, $component, [...ServiceDiscovery::DEFAULT_EXCLUDE, ...$exclude], sourceDirectory: 'classes'),
        ];

        KernelPasses::register($builder, $facades);

        foreach (self::EXPOSED as $id) {
            if ($builder->hasAlias($id)) {
                $builder->getAlias($id)->setPublic(true);
            } else {
                $builder->getDefinition($id)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            }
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

    /**
     * The shortname of a fixture's external service: `local_x` gives `x_api`.
     */
    public static function tokenService(string $component): string
    {
        return substr($component, 6) . '_api';
    }

    /**
     * The file whose presence makes a fixture's boot fail, in the site's dataroot.
     */
    public static function brokenFlag(string $component): string
    {
        global $CFG;

        return $CFG->dataroot . '/' . $component . '.broken';
    }
}
