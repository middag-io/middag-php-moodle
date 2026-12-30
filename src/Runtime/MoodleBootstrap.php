<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Runtime;

use core\exception\require_login_exception;
use core\exception\required_capability_exception;
use core_useragent;
use LogicException;
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Contract\RecurringTurnInterface;
use Middag\Framework\Bus\Contract\RecurringTurnStoreInterface;
use Middag\Framework\Bus\DeliveryPolicies;
use Middag\Framework\Bus\Schedule\QueuedTurns;
use Middag\Framework\Cache\CacheBindings;
use Middag\Framework\Database\AfterCommitQueue;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\TransactionManagerInterface;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\ArgumentResolver\ArgumentResolverDefinitions;
use Middag\Framework\Http\Client\DestinationGuardInterface;
use Middag\Framework\Http\Client\GuardedHttpClient;
use Middag\Framework\Http\Client\RequestIdHttpClient;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Http\HttpClientFactory;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Http\Inertia\SharedPropsProviderInterface;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Http\Session\HostSessionStorage;
use Middag\Framework\Http\Session\SessionTarget;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Contract\BootstrapInterface;
use Middag\Framework\Kernel\Contract\ComponentNameResolverInterface;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Framework\Kernel\Version\LibraryVersionNoticeInterface;
use Middag\Framework\Logging\Contract\ActorResolverInterface;
use Middag\Framework\Logging\Contract\SecretRedactorInterface;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Observability\RequestId;
use Middag\Framework\Privacy\StoredMessagesPlace;
use Middag\Framework\Runtime\Internal\StandaloneConsole;
use Middag\Framework\Shared\Contract\InputTimeZoneProviderInterface;
use Middag\Framework\Translation\MissingTexts;
use Middag\Framework\Translation\Resolver\ViolationKeyMap;
use Middag\Framework\Translation\ScreenText;
use Middag\Framework\Translation\StandaloneTranslator;
use Middag\Framework\Translation\TranslationProbeInterface;
use Middag\Moodle\Bus\GivenUpTasks;
use Middag\Moodle\Bus\MoodleAdhocTransportFactory;
use Middag\Moodle\Bus\MoodleFailureTransportFactory;
use Middag\Moodle\Bus\MoodleRecurringTurn;
use Middag\Moodle\Bus\MoodleRecurringTurnStore;
use Middag\Moodle\Bus\MoodleStoredMessages;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Bus\UnreadableRows;
use Middag\Moodle\Config\MoodleConfigResolver;
use Middag\Moodle\Database\AfterCommit;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use Middag\Moodle\Domain\Task\AdhocService;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;
use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Form\MformFieldMapper;
use Middag\Moodle\Form\StandardFormResolver;
use Middag\Moodle\Http\Client\MoodleDestinationGuard;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Http\Inertia\MoodleInertiaBootstrap;
use Middag\Moodle\Http\MoodleInputTimeZoneProvider;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Http\Security\MoodleApiFormatListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Http\Security\MoodleXsrfCookieListener;
use Middag\Moodle\Http\Session\MoodleFlashShareListener;
use Middag\Moodle\Http\Session\MoodleSessionStorage;
use Middag\Moodle\Logging\MoodleActorResolver;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Output\Contract\ViewAdapterInterface;
use Middag\Moodle\Output\MoodleView;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Privacy\PrivacyProviders;
use Middag\Moodle\Runtime\Container\FailSafeLoggerPass;
use Middag\Moodle\Runtime\Container\FailSafeLoggerReferencesPass;
use Middag\Moodle\Runtime\Container\MoodleCheckingPass;
use Middag\Moodle\Runtime\Container\MoodleErrorLoggerPass;
use Middag\Moodle\Runtime\Container\MoodleHostEntryPass;
use Middag\Moodle\Runtime\Container\MoodleLeftOutPass;
use Middag\Moodle\Runtime\Container\MoodleListenerPass;
use Middag\Moodle\Runtime\Container\MoodleLogTracePass;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Support\TaskSupport;
use Middag\Moodle\Translation\MoodleTranslator;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use moodle_database;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The Moodle bindings of the framework's ports, for one plugin.
 *
 * The consumer's composition root builds it with its component and its
 * messenger failure table and calls {@see configure()} on a fresh builder.
 * Every binding is private; the framework's `HostVisibilityPass` publishes
 * only facade accessors and ids tagged `middag.host_entry`, and the library
 * adds no visibility pass of its own. No `moodle.*` synthetic service exists:
 * adapters read Moodle's globals themselves.
 *
 * The access ports are bound always, with no option to skip them: the
 * authenticator ({@see MoodleAuthenticator}), the capability checker over the
 * {@see MoodleCapabilityMap} that the composition registers (a build without
 * it fails the compile and names the checker and the map),
 * the sesskey verifier and the login policy. With the authenticator always
 * bound, the framework derives `AccessDefault::RequireLogin`, and a
 * composition that drops the authenticator fails its boot naming the route.
 * The framework's gate receives them by constructor.
 *
 * The ports bind here too: the mail transport ({@see MoodleMailTransport}) with
 * a `MailerInterface` over it, the translator with its probe, and the outbound
 * HTTP client: the framework's `GuardedHttpClient` with the Moodle destination
 * guard, as `HttpClientInterface`, and its PSR-18 view as `ClientInterface`. The cache
 * service `cache.app` is the composition root's: the adapter needs the
 * plugin's own component and MUC area. A composition that
 * exposes an API to web-service tokens sets `$acceptedTokenServices` on the
 * `MoodleAuthenticator` definition after this call.
 *
 * @api
 */
final readonly class MoodleBootstrap implements BootstrapInterface
{
    /**
     * @param string      $component    the plugin's component, such as `local_example`
     * @param null|string $failureTable the plugin's messenger failure table, behind the DSN
     *                                  `moodle-failed://default`; null for a plugin without one:
     *                                  no adhoc transport, or another durable failure transport
     * @param string      $flashBag     `FlashBag::class` (a message lives until it is read) or
     *                                  `AutoExpireFlashBag::class` (a message lives exactly one request)
     * @param null|string $facadeBase   the plugin's facade base, a class that extends `AbstractFacade`
     *                                  and whose `facadeSlot()` returns the class itself; the
     *                                  build then refuses a facade on the default slot or on another
     *                                  plugin's (`FacadeSwapPass`, `middag.facade_base`). Null only
     *                                  for a plugin without facades
     */
    public function __construct(
        private string $component,
        private ?string $failureTable = null,
        private string $flashBag = FlashBag::class,
        private ?string $facadeBase = null,
    ) {
        if ($failureTable === '') {
            throw new LogicException(sprintf('The plugin %s passes an empty messenger failure table name; pass null for a plugin without a failure table.', $component));
        }
    }

    public function configure(ContainerBuilder $builder): void
    {
        $builder->register(HostComponentContextInterface::class, MoodleHostContext::class)
            ->setFactory([MoodleHostContext::class, 'fromComponent'])
            ->setArguments([$this->component]);

        $builder->register(ComponentNameResolverInterface::class, MoodleComponentNameResolver::class)
            ->setArguments([$this->component]);

        $builder->register(ConfigResolverInterface::class, MoodleConfigResolver::class)
            ->setArguments([$this->component]);

        $builder->register(moodle_database::class, moodle_database::class)
            ->setFactory([self::class, 'database']);
        // A host entry: Kernel::bindModelSlot() reads it at boot. It is a lazy
        // proxy of the interface, so the boot reads no `$DB` before a query.
        $builder->register(ConnectionAdapterInterface::class, MoodleConnectionAdapter::class)
            ->setArguments([new Reference(moodle_database::class), $this->component])
            ->setLazy(true)
            ->addTag('proxy', ['interface' => ConnectionAdapterInterface::class])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // The router the composition root binds is the container's URL
        // generator: the framework's redirectToRoute() generates through it.
        $builder->setAlias(UrlGeneratorInterface::class, RouterInterface::class);

        // The plugin's Inertia configuration, written by the framework's
        // InertiaRequestListener on the main request: the bundle path, the URL
        // generator over the router (Inertia redirects) and the first visit in
        // Moodle's layout. The shared props are provider services (configureSession).
        $builder->register(InertiaConfiguration::class, InertiaConfiguration::class)
            ->setFactory([MoodleInertiaBootstrap::class, 'configuration'])
            ->setArguments([new Reference(RouterInterface::class), $this->component]);

        $builder->register(MaintenanceGateInterface::class, MoodleMaintenanceGate::class);
        $builder->register(ViewAdapterInterface::class, MoodleView::class);

        // What the framework would bind by itself is no choice of the plugin.
        $defaults = new ContainerBuilder(new ParameterBag($builder->getParameterBag()->all()));
        FrameworkDefaults::register($defaults);

        // A log line says who acted: the framework's default answers `system`.
        if (self::isFree($builder, $defaults, ActorResolverInterface::class)) {
            $builder->register(ActorResolverInterface::class, MoodleActorResolver::class);
        }

        // Over the same $DB as the connection.
        if (self::isFree($builder, $defaults, TransactionManagerInterface::class)) {
            $builder->register(TransactionManagerInterface::class, TransactionManager::class);
        }

        // A time typed without an offset is read in the user's zone.
        if (self::isFree($builder, $defaults, InputTimeZoneProviderInterface::class)) {
            $builder->register(InputTimeZoneProviderInterface::class, MoodleInputTimeZoneProvider::class);
        }

        $this->configureAccess($builder);
        $this->configureSession($builder);
        $this->configurePorts($builder);

        $this->configureTrace($builder, $defaults);

        $builder->register(RecurringTurnInterface::class, MoodleRecurringTurn::class)
            ->setArguments([$this->component]);

        // With it, the framework keeps the turn of a run that goes to the queue.
        if (self::isFree($builder, $defaults, RecurringTurnStoreInterface::class)) {
            $builder->register(RecurringTurnStoreInterface::class, MoodleRecurringTurnStore::class)
                ->setArguments([$this->component, new Reference(ConnectionAdapterInterface::class)]);
        }

        $builder->register(LoggerInterface::class, MoodleLogger::class)
            ->setArguments([
                new Reference(LogTrace::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
                new Reference(SecretRedactorInterface::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // The list of the transaction boundaries of $DB: with it the cache
        // stays out of an open transaction.
        $builder->register(AfterCommitQueue::class, AfterCommitQueue::class)
            ->setFactory([AfterCommit::class, 'queue'])
            ->setArguments([new Reference(moodle_database::class)]);
        $this->bindDefaultCacheAgain($builder, $defaults);

        // The host emitter: the first value of a header replaces what Moodle
        // queued. It logs through the kernel's error logger, never MoodleLogger.
        $builder->register(ResponseEmitterInterface::class, MoodleResponseEmitter::class)
            ->setArguments([new Reference(HttpKernelFactory::ERROR_LOGGER_ID, ContainerBuilder::NULL_ON_INVALID_REFERENCE)])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // The one build-time read of Moodle's configuration.
        $builder->setParameter('kernel.debug', MoodleContainerCache::debug());
        $builder->setParameter('middag.moodle.component', $this->component);
        $builder->setParameter('middag.moodle.failure_table', $this->failureTable);

        // Two plugins share one process: a facade on the default slot, or on
        // another plugin's, would resolve through whichever booted last
        // (FW-016, FW-022). FacadeSwapPass refuses it at the compile.
        if ($this->facadeBase !== null) {
            $builder->setParameter(FacadeSwapPass::FACADE_BASE_PARAMETER, $this->facadeBase);
        }

        $this->configureMessenger($builder);
        $this->configureLibraryGuard($builder);

        // The plugin's privacy providers, read by the privacy delegate through the kernel.
        $builder->register(PrivacyProvider::PROVIDERS_ID, PrivacyProviders::class)
            ->setArguments([new ServiceLocatorArgument(new TaggedIteratorArgument(PrivacyProvider::PROVIDER_TAG, needsIndexes: true))])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        $builder->addCompilerPass(new MoodleHostEntryPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, MoodleHostEntryPass::PRIORITY);
        $builder->addCompilerPass(new MoodleCheckingPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, MoodleCheckingPass::PRIORITY);
        $builder->addCompilerPass(new MoodleErrorLoggerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, MoodleErrorLoggerPass::PRIORITY);
        $builder->addCompilerPass(new FailSafeLoggerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, FailSafeLoggerPass::PRIORITY);
        $builder->addCompilerPass(new FailSafeLoggerReferencesPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $builder->addCompilerPass(new MoodleLeftOutPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, MoodleLeftOutPass::PRIORITY);
        $builder->addCompilerPass(new MoodleListenerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION);
        $builder->addCompilerPass(new MoodleLogTracePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION);
    }

    public function platform(): string
    {
        return 'moodle';
    }

    public function getProjectRoot(): string
    {
        return MoodleHostContext::fromComponent($this->component)->basePath() ?? '';
    }

    /**
     * @return array{component: string, failure_table: null|string}
     */
    public function getOptions(): array
    {
        return ['component' => $this->component, 'failure_table' => $this->failureTable];
    }

    public function component(): string
    {
        return $this->component;
    }

    public function failureTable(): ?string
    {
        return $this->failureTable;
    }

    /**
     * The factory of Moodle's database handle; the definition holds no `$CFG` value.
     *
     * @internal
     */
    public static function database(): moodle_database
    {
        global $DB;

        if (!$DB instanceof moodle_database) {
            throw new LogicException('Moodle\'s $DB is not set up.');
        }

        return $DB;
    }

    /**
     * The factory of the outbound HTTP client: `GuardedHttpClient` over
     * `HttpClient::create()`, with the proxy options of the guard given to both
     * the transport and the guarded client, so they agree on which URL is
     * proxied. Redirects are followed by `GuardedHttpClient`, each hop checked.
     *
     * @internal
     */
    public static function httpClient(MoodleDestinationGuard $guard): GuardedHttpClient
    {
        $proxyOptions = $guard->clientOptions();
        $options = $proxyOptions + [
            'timeout' => 30,
            'verify_peer' => true,
            'verify_host' => true,
        ];

        if (class_exists(core_useragent::class)) {
            $options['headers'] = ['User-Agent' => core_useragent::get_moodlebot_useragent()];
        }

        return (new GuardedHttpClient(HttpClient::create($options), $guard))->withOptions($proxyOptions);
    }

    /**
     * Whether Moodle's own binding may take the id: nobody bound it, or it is
     * what `FrameworkDefaults` binds by itself. So the plugin may call the two in
     * either order, and what the plugin bound stays.
     */
    private static function isFree(ContainerBuilder $builder, ContainerBuilder $defaults, string $id): bool
    {
        if ($builder->hasAlias($id)) {
            return $defaults->hasAlias($id) && (string) $builder->getAlias($id) === (string) $defaults->getAlias($id);
        }

        // By value: the two were built one after the other.
        return !$builder->hasDefinition($id) || ($defaults->hasDefinition($id) && $builder->getDefinition($id) == $defaults->getDefinition($id));
    }

    /**
     * Whether somebody gave the parameter a value: the framework's default is
     * that it is not known.
     */
    private static function says(ContainerBuilder $builder, string $parameter): bool
    {
        return $builder->hasParameter($parameter) && $builder->getParameter($parameter) !== LogTrace::UNKNOWN;
    }

    /**
     * The cache that the framework bound before this bootstrap knows neither the
     * transactions of `$DB` nor the component. It is bound again, now that both
     * are here. A pool of the plugin stays.
     */
    private function bindDefaultCacheAgain(ContainerBuilder $builder, ContainerBuilder $defaults): void
    {
        $again = false;

        foreach ([CacheBindings::SERVICE_ID, CacheBindings::PROXY_SERVICE_ID] as $id) {
            if ($builder->hasDefinition($id) && self::isFree($builder, $defaults, $id)) {
                $builder->removeDefinition($id);
                $again = true;
            }
        }

        if ($again) {
            $directory = $builder->hasParameter('kernel.cache_dir') ? $builder->getParameter('kernel.cache_dir') : null;
            $environment = $builder->hasParameter('kernel.environment') ? $builder->getParameter('kernel.environment') : 'prod';
            CacheBindings::register($builder, is_string($directory) ? $directory : null, is_string($environment) ? $environment : 'prod');
        }
    }

    /**
     * The trace of a log line, which says who acted. It asks Moodle's user
     * context without binding it as the port: binding it would change the user
     * that queued work runs as. {@see MoodleLogTracePass} gives it the plugin's own,
     * when the plugin binds one.
     */
    private function registerLogTrace(ContainerBuilder $builder, ContainerBuilder $defaults): void
    {
        if (!self::isFree($builder, $defaults, LogTrace::class)) {
            return;
        }

        foreach ([LogTrace::VERSION_PARAMETER, LogTrace::ENVIRONMENT_PARAMETER] as $parameter) {
            if (!$builder->hasParameter($parameter)) {
                $builder->setParameter($parameter, LogTrace::UNKNOWN);
            }
        }

        $builder->register(LogTrace::class, LogTrace::class)
            ->setArguments([
                new Reference(RequestId::class),
                '%' . LogTrace::VERSION_PARAMETER . '%',
                '%' . LogTrace::ENVIRONMENT_PARAMETER . '%',
                new Definition(MoodleUserContext::class),
            ]);
    }

    /**
     * What a log line says of the request and of the plugin: a parameter the
     * composition set before stays.
     */
    private function configureTrace(ContainerBuilder $builder, ContainerBuilder $defaults): void
    {
        if (!$builder->has(RequestId::class)) {
            $builder->register(RequestId::class, RequestId::class);
        }

        if (!self::says($builder, LogTrace::ENVIRONMENT_PARAMETER) && $builder->hasParameter('kernel.environment')) {
            $builder->setParameter(LogTrace::ENVIRONMENT_PARAMETER, $builder->getParameter('kernel.environment'));
        }

        if (!self::says($builder, LogTrace::VERSION_PARAMETER)) {
            try {
                $builder->setParameter(LogTrace::VERSION_PARAMETER, MoodleContainerCache::diskVersion($this->component));
            } catch (MoodleConfigurationException) {
                // No version.php to read: the line says `unknown`.
            }
        }

        $this->registerLogTrace($builder, $defaults);
    }

    /**
     * The plugin's `Session`: a `HostSession` over its {@see MoodleSessionStorage},
     * with bag keys of the plugin, the framework's session listeners (no save
     * listener: Moodle writes and closes the session) and the merge of Moodle's
     * notification queue into the `flash` prop.
     */
    private function configureSession(ContainerBuilder $builder): void
    {
        $builder->register(MoodleSessionStorage::class, MoodleSessionStorage::class)
            ->setArguments([$this->component]);
        $builder->setAlias(HostSessionStorage::class, MoodleSessionStorage::class);

        HttpKernelFactory::registerSession($builder, SessionTarget::Host, [
            'attributes_key' => MoodleSessionStorage::bagKey($this->component, 'attributes'),
            'flash_key' => MoodleSessionStorage::bagKey($this->component, 'flashes'),
            'flash_bag' => $this->flashBag,
            'host_storage' => MoodleSessionStorage::class,
        ]);

        $builder->register(MoodleFlashShareListener::class, MoodleFlashShareListener::class)
            ->setArguments([new Reference(MoodleSessionStorage::class)])
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::REQUEST,
                'method' => '__invoke',
                'priority' => MoodleFlashShareListener::PRIORITY,
            ]);

        // The host shared props: one private provider of this container.
        $builder->register(InertiaSharedProps::class, InertiaSharedProps::class)
            ->setArguments([
                new Reference(MoodleCapabilityMap::class),
                new Reference(NavigationRegistryInterface::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
            ])
            ->addTag(SharedPropsProviderInterface::TAG);
    }

    /**
     * The mail transport and the mailer over it, the translator and its probe,
     * and the Moodle refusals in the error listener's mapping.
     *
     * The framework builds the `ErrorListener` logger itself; the
     * {@see MoodleErrorLoggerPass} keeps `MoodleLogger` out of it. The cache
     * service `cache.app` is not bound here: the adapter needs the plugin's own
     * component and MUC area, so the composition root defines it.
     */
    private function configurePorts(ContainerBuilder $builder): void
    {
        $dispatcher = new Reference('event_dispatcher', ContainerBuilder::NULL_ON_INVALID_REFERENCE);

        $builder->register(MoodleMailTransport::class, MoodleMailTransport::class)
            ->setArguments([$dispatcher, new Reference(HttpKernelFactory::ERROR_LOGGER_ID, ContainerBuilder::NULL_ON_INVALID_REFERENCE)]);
        $builder->setAlias(TransportInterface::class, MoodleMailTransport::class);
        $builder->register(MailerInterface::class, Mailer::class)
            // By the interface: the framework puts there what holds for every e-mail.
            ->setArguments([new Reference(TransportInterface::class), null, $dispatcher]);

        StandaloneTranslator::registerMissingTexts($builder);
        $builder->findDefinition(MissingTexts::class)
            // The default logger writes a warning only on a site with debug on.
            ->setArgument(0, new Reference(HttpKernelFactory::ERROR_LOGGER_ID, ContainerBuilder::NULL_ON_INVALID_REFERENCE));
        $builder->register(MoodleTranslator::class, MoodleTranslator::class)
            ->setArguments([new Reference(HostComponentContextInterface::class), new Reference(MissingTexts::class)]);
        $builder->setAlias(TranslatorInterface::class, MoodleTranslator::class);
        $builder->setAlias(TranslationProbeInterface::class, MoodleTranslator::class);
        // The mapper of a Moodle form: autowiring gives the plugin one that
        // knows its pickers and says in the log which label has no translation.
        // The renderer stays out: its file loads Moodle's form library.
        if (!$builder->has(MformFieldMapper::class)) {
            $builder->register(MformFieldMapper::class, MformFieldMapper::class)
                ->setArguments([
                    new Reference(EntitySourceRegistry::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
                    new Reference(ScreenText::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
                    new Reference(InputTimeZoneProviderInterface::class),
                ]);
        }

        // A file, a date and a duration of a Moodle form do not come as one value.
        $builder->register(StandardFormResolver::class, StandardFormResolver::class)
            ->setDecoratedService('argument_resolver.form')
            ->setArguments([new Reference('.inner'), new Reference(ArgumentResolverDefinitions::FORM_LOCATOR)]);

        // The violation key map is a private service under its class id; a
        // plugin swaps it by redefining that id in its composition root.
        $builder->register(ViolationKeyMap::class, ViolationKeyMap::class);

        $this->configureHttpClient($builder);

        // Moodle's own refusals are not server errors: they log at notice with the status they answer.
        $mapping = $builder->hasParameter('middag.exceptions_mapping') ? $builder->getParameter('middag.exceptions_mapping') : [];
        $mapping = is_array($mapping) ? $mapping : [];

        foreach ([
            required_capability_exception::class => Response::HTTP_FORBIDDEN,
            require_login_exception::class => Response::HTTP_UNAUTHORIZED,
        ] as $class => $status) {
            $mapping[$class] ??= ['log_level' => 'notice', 'status_code' => $status, 'log_channel' => null];
        }

        $builder->setParameter('middag.exceptions_mapping', $mapping);
    }

    /**
     * The outbound HTTP client: `GuardedHttpClient` over Symfony's client, with
     * the Moodle destination guard, and its PSR-18 view. No definition holds a
     * `$CFG` value: the guard reads the proxy settings when it is built.
     */
    private function configureHttpClient(ContainerBuilder $builder): void
    {
        $builder->register(MoodleDestinationGuard::class, MoodleDestinationGuard::class)
            ->setFactory([MoodleDestinationGuard::class, 'fromMoodle']);
        $builder->setAlias(DestinationGuardInterface::class, MoodleDestinationGuard::class);
        if (!$builder->has(RequestId::class)) {
            $builder->register(RequestId::class, RequestId::class);
        }

        // The guarded client, sending the id of the request with each call.
        $builder->register(HttpClientInterface::class, RequestIdHttpClient::class)
            ->setArguments([
                (new Definition(GuardedHttpClient::class))
                    ->setFactory([self::class, 'httpClient'])
                    ->setArguments([new Reference(MoodleDestinationGuard::class)]),
                new Reference(RequestId::class),
            ]);
        $builder->register(ClientInterface::class, Psr18Client::class)
            ->setFactory([HttpClientFactory::class, 'createPsr18'])
            ->setArguments([new Reference(HttpClientInterface::class)]);
    }

    /**
     * The two transport factories and the middleware of Messenger on Moodle.
     *
     * The tagging pass completes the rest at compile time: the failure table
     * check, the `messenger:failed:*` commands and the middleware position.
     */
    private function configureMessenger(ContainerBuilder $builder): void
    {
        if (!$builder->has(AdhocServiceInterface::class)) {
            $builder->register(TaskSupport::class, TaskSupport::class);
            $builder->register(AdhocServiceInterface::class, AdhocService::class)
                ->setArguments([new Reference(TaskSupport::class), new Reference(ComponentNameResolverInterface::class)]);
        }

        $logger = new Reference(HttpKernelFactory::ERROR_LOGGER_ID, ContainerBuilder::NULL_ON_INVALID_REFERENCE);

        $builder->register(MoodleAdhocTransportFactory::class, MoodleAdhocTransportFactory::class)
            ->setArguments([new Reference(AdhocServiceInterface::class), $logger, null, new Reference(DeliveryPolicies::class), new Reference(QueuedTurns::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE)])
            ->addTag('messenger.transport_factory');
        // Each script has its own: it adds a listener to the dispatcher of the plugin.
        $builder->register(StandaloneConsole::class, StandaloneConsole::class)
            ->setShared(false)
            ->setArguments(['', new Reference(EventDispatcherRegistrar::SERVICE_ID)])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        if ($this->failureTable !== null) {
            $builder->register(UnreadableRows::class, UnreadableRows::class)
                ->setArguments([$this->failureTable])
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            $builder->getDefinition(MoodleAdhocTransportFactory::class)
                ->setArgument(2, new Reference(UnreadableRows::class));
            $builder->register(GivenUpTasks::class, GivenUpTasks::class)
                ->setArguments([$this->component, new Reference(CommandSerializer::class), new Reference(HttpKernelFactory::ERROR_LOGGER_ID), new Reference(QueuedTurns::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE)])
                ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            $builder->register(MoodleFailureTransportFactory::class, MoodleFailureTransportFactory::class)
                ->setArguments([$this->failureTable, $logger, $this->component, new Reference(QueuedTurns::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE)])
                ->addTag('messenger.transport_factory');
            $builder->register(MoodleStoredMessages::class, MoodleStoredMessages::class)
                ->setArguments([$this->failureTable, $this->component, new Reference(CommandSerializer::class)]);
            StoredMessagesPlace::register($builder, new Reference(MoodleStoredMessages::class));
        }

        $builder->register('messenger.middleware.' . MoodleUserContextMiddleware::ID, MoodleUserContextMiddleware::class);
    }

    /**
     * The framework's library version guard with the Moodle notice. Both log
     * through the kernel's error logger, never `MoodleLogger`; the kernel runs
     * the guard at the end of its first boot, and the checking pass refuses a
     * container that binds the null notice.
     */
    private function configureLibraryGuard(ContainerBuilder $builder): void
    {
        $logger = new Reference(HttpKernelFactory::ERROR_LOGGER_ID);

        $builder->register(LibraryVersionNoticeInterface::class, MoodleLibraryVersionNotice::class)
            ->setArguments([$this->component, $logger]);
        $builder->register(LibraryVersionGuard::class, LibraryVersionGuard::class)
            ->setArguments([$logger, new Reference(LibraryVersionNoticeInterface::class)])
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
    }

    /**
     * The Moodle strategies of the framework's access gate.
     */
    private function configureAccess(ContainerBuilder $builder): void
    {
        // The map is the consumer's: without it the compile fails with the
        // reference error that names the checker and the map.
        $builder->register(MoodleAuthenticator::class, MoodleAuthenticator::class)
            ->setArguments([
                '$requests' => new Reference(HttpKernelFactory::REQUEST_STACK_ID),
                '$acceptedTokenServices' => [],
            ])
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::REQUEST,
                'method' => 'markEntry',
                'priority' => MoodleAuthenticator::ENTRY_PRIORITY,
            ])
            // Before the one line of the log, which ErrorListener writes at 0.
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::EXCEPTION,
                'method' => 'nameTheHeader',
                'priority' => 1,
            ]);
        $builder->setAlias(AuthenticatorInterface::class, MoodleAuthenticator::class);

        // An unmapped key is logged through the kernel's error logger.
        $builder->register(CapabilityCheckerInterface::class, MoodleCapabilityChecker::class)
            ->setArguments([
                new Reference(MoodleCapabilityMap::class),
                new Reference(HttpKernelFactory::ERROR_LOGGER_ID, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
            ]);
        $builder->register(CsrfTokenVerifierInterface::class, MoodleSesskeyVerifier::class)
            ->setArguments([new Reference(MoodleAuthenticator::class)]);
        $builder->register(HostLoginPolicyInterface::class, MoodleLoginPolicy::class)
            ->setArguments([new Reference(MoodleAuthenticator::class)]);

        $builder->register(MoodleApiFormatListener::class, MoodleApiFormatListener::class)
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::REQUEST,
                'method' => '__invoke',
                'priority' => MoodleApiFormatListener::PRIORITY,
            ]);

        $builder->register(MoodleXsrfCookieListener::class, MoodleXsrfCookieListener::class)
            ->addTag('kernel.event_listener', [
                'event' => KernelEvents::RESPONSE,
                'method' => '__invoke',
                'priority' => MoodleXsrfCookieListener::PRIORITY,
            ]);
    }
}
