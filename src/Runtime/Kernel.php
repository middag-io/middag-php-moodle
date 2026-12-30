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

use Closure;
use core\component as core_component;
use core_shutdown_manager;
use LogicException;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Exception\ErrorCode;
use Middag\Framework\Exception\MiddagLifecycleViolationException;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Http\FatalErrorHandler;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\AccessRequirements;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Http\Session\SessionCacheControlListener;
use Middag\Framework\Kernel\Bootstrap\BootIsolateFailurePolicy;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\ContainerFactory as FrameworkContainerFactory;
use Middag\Framework\Kernel\Contract\BootFailurePolicyInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\HostKernelInterface;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Facade\FacadeSwapRegistry;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Kernel\Module\ModuleLoader;
use Middag\Framework\Kernel\ShutdownCleanup;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Framework\Logging\LogTrace;
use Middag\Framework\Observability\ErrorReports;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Http\RequestOrigin;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Http\Security\MoodleLoginPolicy;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\MoodleLogger;
use Middag\Moodle\Runtime\Container\FailSafeLoggerPass;
use Middag\Moodle\Runtime\Container\MoodleLeftOutPass;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Throwable;

/**
 * The base kernel of every plugin.
 *
 * A plugin declares `final class Kernel extends \Middag\Moodle\Runtime\Kernel`
 * and names its component, its facade base, its Model base and its builder.
 * Every public method is static and reaches the instance of `static::class`:
 * two plugins are two classes, so they hold two instances, two containers,
 * two facade slots and two Model slots, and a callback reaches only its own
 * plugin's kernel. A static call on this base class throws.
 *
 * Services are private by default. {@see get()} reads only the ids the
 * framework's {@see HostVisibilityPass} made public: facade accessors and the
 * ids tagged `middag.host_entry`.
 *
 * Moodle's choice for each lifecycle point {@see HostKernelInterface} leaves
 * host-defined:
 *
 * - while Moodle is being installed or updated the plugin does not start, not
 *   even where it already had: every call throws {@see KernelBootException}, and
 *   nothing is kept, so it starts when the update ends;
 * - a page of a plugin that did not start ({@see handle()},
 *   {@see handleReturning()} and {@see handleRequest()}) answers 503, with no
 *   word about the cause;
 * - a boot failure: {@see init()} throws {@see KernelBootException}, which
 *   wraps the cause, and the kernel keeps it for the process, so every later
 *   call of the same plugin ({@see init()}, {@see container()}, {@see get()},
 *   an entry) rethrows the same exception without building again, with
 *   {@see KernelBootException::isRepeat()} true. A call that reaches the
 *   plugin's kernel from inside its own boot throws `LogicException`;
 * - {@see container()} before {@see init()} boots the kernel lazily, so a
 *   consumer need not call {@see init()} first;
 * - {@see handle()} runs only from the serving plugin's host entry, once per
 *   request, and throws `LogicException` anywhere else. It boots the kernel
 *   before it checks the entry. {@see handleReturning()} and
 *   {@see handleRequest()} are the calls for any other place.
 *
 * @api
 */
abstract class Kernel implements HostKernelInterface
{
    /** The setting of the plugin with the last version that started. */
    private const string STARTED_VERSION = 'middag_started_version';

    /** The value of the hidden input that `MoodleQuickForm_select` puts before a list of many. */
    private const string EMPTY_LIST = '_qf__force_multiselect_submission';

    /** @var array<class-string<self>, self> the booted kernel of each plugin */
    private static array $instances = [];

    /** @var array<class-string<self>, MoodleHostContext> the component context of each plugin, built without a boot */
    private static array $components = [];

    /** @var array<class-string<self>, true> the plugins whose kernel is booting */
    private static array $booting = [];

    /** @var array<class-string<self>, KernelBootException> the boot failure of each plugin, kept for the process */
    private static array $failedBoots = [];

    /** @var null|class-string<self> the plugin that serves the request, decided from the received request and written once */
    private static ?string $servingPlugin = null;

    /** Whether the fatal-error and shutdown guard is registered; the serving plugin's entry writes it once */
    private static bool $shutdownGuardRegistered = false;

    private ?ContainerInterface $container = null;

    /** Whether this plugin's host entry already ran: every later handling is a sub-request */
    private bool $entryTaken = false;

    private ?RouterInterface $router = null;

    /** @var null|array{0: int, 1: Request} the request built for callbacks outside the kernel, with the user it was built for */
    private ?array $callbackRequest = null;

    final private function __construct(
        private readonly ContainerFactory $factory,
    ) {}

    /**
     * Boot this plugin's kernel. Nothing happens once it is booted.
     *
     * @throws KernelBootException when the boot failed, now or earlier in the process
     */
    public static function init(): void
    {
        self::instance();
    }

    /**
     * The plugin's container. The first call boots the kernel when
     * {@see init()} did not.
     *
     * @throws KernelBootException when the boot failed, now or earlier in the process
     */
    public static function container(): ContainerInterface
    {
        $instance = self::instance();

        return $instance->container ?? throw new LogicException(sprintf('The kernel of %s holds no container.', static::class));
    }

    /**
     * The plugin's component context. It never boots the kernel.
     */
    public static function component(): HostComponentContextInterface
    {
        return self::context(self::pluginClass());
    }

    /**
     * Read a public service of this plugin's container.
     *
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : object)
     *
     * @throws KernelBootException      when the boot of the plugin's kernel failed
     * @throws ServiceNotFoundException for an id that is not public; the message names the host entry tag
     */
    public static function get(string $id): object
    {
        $container = static::container();

        if (!$container->has($id)) {
            throw new ServiceNotFoundException($id, msg: sprintf(
                'The service "%s" is not a public service of %s. Services are private by default: tag the definition "%s" in the composition root to read it from outside the container.',
                $id,
                static::class,
                HostVisibilityPass::HOST_ENTRY_TAG,
            ));
        }

        // The logger that the plugin bound keeps its id, and the protected one is beside it.
        $service = $container->get($id === LoggerInterface::class && $container->has(FailSafeLoggerPass::ID) ? FailSafeLoggerPass::ID : $id);

        if (!\is_object($service)) {
            throw new LogicException(sprintf('The service "%s" of %s is not an object.', $id, static::class));
        }

        return $service;
    }

    /**
     * Decide the access of an action for a callback that runs outside the kernel.
     *
     * The requirements come from the framework's reader and the decision from
     * the plugin's own gate. While the kernel handles a request, the main
     * request decides; otherwise one request built by {@see request()} is
     * pushed onto the request stack and popped in `finally`, and it is kept
     * with the user it was built for, so the login check runs once per user.
     *
     * @param class-string $class
     */
    public static function decideForAction(string $class, string $method): AccessOutcome
    {
        $instance = self::instance();
        $reader = static::get(HttpKernelFactory::ACCESS_READER_ID);
        $gate = static::get(HttpKernelFactory::ACCESS_GATE_ID);

        if (!$reader instanceof AccessRequirementReader || !$gate instanceof AccessGate) {
            throw new LogicException(sprintf("The access gate of %s is not the framework's.", static::class));
        }
        $stack = static::get(HttpKernelFactory::REQUEST_STACK_ID);

        if (!$stack instanceof RequestStack) {
            throw new LogicException(sprintf('The "%s" service of %s is not a request stack.', HttpKernelFactory::REQUEST_STACK_ID, static::class));
        }

        $loginPolicy = static::get(HostLoginPolicyInterface::class);

        if (!$loginPolicy instanceof MoodleLoginPolicy) {
            throw new LogicException(sprintf('The login policy of %s is not the Moodle one.', static::class));
        }

        // The requirements of the decided action, its CSRF opt-out included;
        // the verifier never reads the route of the request.
        $requirements = $reader->forAction($class, $method);

        $main = $stack->getMainRequest();

        if ($main instanceof Request) {
            return self::decide($gate, $loginPolicy, $requirements, $main, $class);
        }

        $request = $instance->callbackRequest();
        $stack->push($request);

        try {
            return self::decide($gate, $loginPolicy, $requirements, $request, $class);
        } finally {
            $stack->pop();
        }
    }

    /**
     * The one construction of the request, from the PHP globals. It applies
     * the scheme, the host and port of `$CFG->wwwroot` and, when given, the
     * base URL, all through the server parameters before the kernel sees the
     * request. It never boots the kernel.
     *
     * The request is HTTPS when Moodle says the site is (`is_https()` or
     * `$CFG->sslproxy`); no trusted proxy is set and no `X-Forwarded-*` header
     * is read. The host and port come from `wwwroot`, not from the `Host`
     * header, so a forged header changes nothing the kernel generates.
     *
     * A base URL such as `/local/shop/index.php` goes into `SCRIPT_NAME`,
     * `SCRIPT_FILENAME` and `PHP_SELF`: the router's `RequestContext` copies the
     * request's base URL on every request, so a value kept only on the context
     * would be overwritten. A null base URL leaves it to the request.
     *
     * A list that a person emptied in a Moodle form comes as an empty list, and
     * not as the text that Moodle's own forms use for it.
     */
    public static function request(?string $baseUrl = null): Request
    {
        self::pluginClass();

        $request = Request::createFromGlobals();
        $server = array_replace($request->server->all(), RequestOrigin::serverParameters());

        if ($baseUrl !== null) {
            $server['SCRIPT_NAME'] = $baseUrl;
            $server['PHP_SELF'] = $baseUrl;
            $server['SCRIPT_FILENAME'] = basename($baseUrl);
            unset($server['ORIG_SCRIPT_NAME']);
        }

        $request = $request->duplicate(server: $server);

        // What a Moodle form sends for a list with nothing chosen.
        foreach ($request->request->all() as $name => $value) {
            if ($value === self::EMPTY_LIST) {
                $request->request->set($name, []);
            }
        }

        return $request;
    }

    /**
     * Dispatch an event through this plugin's dispatcher, with the Symfony
     * signature. An exception of a listener is not wrapped.
     *
     * @throws MiddagLifecycleViolationException when the container has no event dispatcher
     */
    public static function dispatch(object $event, ?string $eventName = null): object
    {
        return EventDispatcherRegistrar::resolve(static::container())->dispatch($event, $eventName);
    }

    /**
     * Rebind a facade accessor for the resolutions after this call: the
     * facade root, {@see get()} and an action argument. An object built
     * before the swap keeps the original.
     */
    public static function swap(string $id, object $instance): void
    {
        $plugin = self::pluginClass();
        $kernel = self::$instances[$plugin] ?? throw new LogicException(sprintf(
            'Cannot swap "%s" before the kernel of %s is booted.',
            $id,
            $plugin,
        ));

        $registry = $kernel->container?->has(FacadeSwapPass::REGISTRY_ID) === true
            ? $kernel->container->get(FacadeSwapPass::REGISTRY_ID)
            : null;

        if (!$registry instanceof FacadeSwapRegistry) {
            throw new LogicException(sprintf('The container of %s was compiled without %s::register().', $plugin, FacadeSwapPass::class));
        }

        // Clear the facade's cached instance and any earlier facade swap first:
        // clearing after the swap would forget the override just set.
        $facadeBase = static::facadeBase();
        $facadeBase::clearResolvedInstance($id);

        $registry->swap($id, $instance);
    }

    /**
     * Forget every plugin's kernel. Only a test may call it.
     *
     * @throws LogicException outside PHPUnit and Behat
     */
    public static function resetAll(): void
    {
        if (!self::flag('PHPUNIT_TEST') && !self::flag('BEHAT_SITE_RUNNING')) {
            throw new LogicException(self::class . '::resetAll() runs only under PHPUnit or Behat.');
        }

        foreach (self::$instances as $kernel) {
            $kernel->factory->reset();
            $kernel->unbindModelSlot();
        }

        self::$instances = [];
        self::$components = [];
        self::$booting = [];
        self::$failedBoots = [];
        self::$servingPlugin = null;
        self::$shutdownGuardRegistered = false;
    }

    /**
     * Handle the request of the PHP globals, emit the response through the
     * host emitter and terminate. It never calls `exit` or `die`: the plugin
     * entry returns and Moodle's shutdown manager runs.
     *
     * Only the serving plugin's host entry may call it, once. A failure of
     * the emitter or of `terminate()` is logged and not rethrown, because the
     * response is already out.
     *
     * @throws LogicException outside the host entry
     */
    public static function handle(?string $baseUrl = null): void
    {
        $request = static::request($baseUrl);

        try {
            $instance = self::instance();
        } catch (KernelBootException $kernelBootException) {
            (new MoodleResponseEmitter())->emit(self::unavailable($kernelBootException, $request));

            return;
        }

        if (!$instance->takesEntry(true)) {
            throw new LogicException(sprintf(
                '%s::handle() emits the response, so only the host entry of the serving plugin may call it, once. Anywhere else call handleReturning() or handleRequest().',
                static::class,
            ));
        }

        $emitter = static::get(ResponseEmitterInterface::class);
        $httpKernel = self::httpKernel();
        $logger = static::errorLogger();

        self::registerShutdownGuard();

        $response = $httpKernel->handle($request, HttpKernelInterface::MAIN_REQUEST);

        try {
            $emitter->emit($response);
        } catch (Throwable $throwable) {
            $logger->error('The response of {kernel} failed while it was emitted: {message}', [
                'kernel' => static::class,
                'message' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);
        }

        self::terminate($httpKernel, $request, $response, $logger);
    }

    /**
     * Handle the request of the PHP globals and return the response without
     * emitting it. Its termination runs at Moodle's shutdown.
     */
    public static function handleReturning(?string $baseUrl = null): Response
    {
        return self::serve(static::request($baseUrl), true);
    }

    /**
     * Handle a request the caller built. It reads no global. Its termination
     * runs at Moodle's shutdown.
     *
     * It is the host entry only when the router bridge calls it for the route
     * Moodle's native router is dispatching; any other call is a sub-request.
     */
    public static function handleRequest(Request $request): Response
    {
        return self::serve($request, false);
    }

    /**
     * Let the plugin that owns the route Moodle's native router is
     * dispatching serve the request. Only the bridge calls it, on `r.php`,
     * before it forwards the converted request to {@see handleRequest()}.
     *
     * @internal
     */
    public static function claimNativeRoute(string $routeComponent): void
    {
        $plugin = self::pluginClass();

        if (self::$servingPlugin !== null || !self::runsNativeRouter()) {
            return;
        }

        if ($routeComponent === self::context($plugin)->componentName() || \in_array($routeComponent, static::modulePlugins(), true)) {
            self::$servingPlugin = $plugin;
        }
    }

    /**
     * The router this plugin's kernel built at boot.
     */
    public static function routing(): RouterInterface
    {
        $instance = self::instance();

        return $instance->router ?? throw new LogicException(sprintf('The kernel of %s holds no router.', static::class));
    }

    /**
     * The error logger of this plugin. It never boots: before a boot, or
     * when the container binds `MoodleLogger`, it is the `error_log()` logger.
     */
    public static function errorLogger(): LoggerInterface
    {
        $kernel = self::$instances[self::pluginClass()] ?? null;

        return self::errorLoggerOf($kernel?->container);
    }

    /** The plugin's frankenstyle component, such as `local_example`. */
    abstract protected static function componentName(): string;

    /**
     * The plugin's facade base. It declares its own `facadeSlot()`.
     *
     * @return class-string<AbstractFacade>
     */
    abstract protected static function facadeBase(): string;

    /**
     * The plugin's Model base. It uses `OwnsModelSlot` itself.
     *
     * @return class-string<Model>
     */
    abstract protected static function modelBase(): string;

    /**
     * The composition root's builder: `Closure(RouterInterface): ContainerInterface`.
     */
    abstract protected static function builder(): Closure;

    /**
     * The plugin's module plugins, read without a boot.
     *
     * @return list<string>
     */
    protected static function modulePlugins(): array
    {
        return [];
    }

    /**
     * The plugin's modules, read from its compiled container. Each runs
     * `register()` and then `boot()` after the slots are bound. One whose
     * `isEnabled()` is false does neither, nor does one that needs it, and the
     * log says why.
     *
     * One that fails stops the plugin when its class is of the plugin, and is
     * left out, with a `critical` line, when it is of another plugin of the
     * site. A plugin that prefers another rule registers a
     * {@see BootFailurePolicyInterface}, such as {@see BootIsolateFailurePolicy}
     * with its own list.
     *
     * @return list<ModuleInterface>
     */
    protected static function modules(ContainerInterface $container): array
    {
        return [];
    }

    private static function errorLoggerOf(?ContainerInterface $container): LoggerInterface
    {
        // The ids of the framework's logger and, in a container of another composition, of PSR-3.
        foreach ([HttpKernelFactory::ERROR_LOGGER_ID, LoggerInterface::class] as $id) {
            $logger = $container instanceof ContainerInterface && $container->has($id) ? $container->get($id) : null;

            if ($logger instanceof LoggerInterface && !$logger instanceof MoodleLogger) {
                return $logger;
            }
        }

        return ErrorLogLogger::filtered();
    }

    /**
     * The gate's decision, then for a page the host's login policy, as the
     * framework's route access listener applies it: `forcelogin` refuses a
     * granted page to a visitor. Only a granted decision is swapped: a refusal
     * of the gate is returned as it is.
     *
     * @param class-string $class the decided action's class: forcelogin follows it, never the request's route
     */
    private static function decide(AccessGate $gate, MoodleLoginPolicy $loginPolicy, AccessRequirements $requirements, Request $request, string $class): AccessOutcome
    {
        $outcome = $gate->decide($requirements, $request);

        if ($outcome === AccessOutcome::Granted && $loginPolicy->loginRequiredForAction($class)) {
            return AccessOutcome::LoginRequired;
        }

        return $outcome;
    }

    /**
     * The booted kernel of `static::class`; the first call boots it.
     */
    private static function instance(): self
    {
        $plugin = self::pluginClass();

        // Not kept: the process of the update goes on after it.
        if ((new MoodleMaintenanceGate())->isUnderMaintenance()) {
            throw KernelBootException::whileMoodleIsUpdated($plugin);
        }

        if (isset(self::$instances[$plugin])) {
            return self::$instances[$plugin];
        }

        if (isset(self::$failedBoots[$plugin])) {
            $failure = self::$failedBoots[$plugin];
            $failure->markRepeated();

            throw $failure;
        }

        if (isset(self::$booting[$plugin])) {
            throw new LogicException(sprintf(
                'The kernel of %s is still booting: a call reached it from its own boot (a module boot(), an observer or a DI export factory).',
                $plugin,
            ));
        }

        self::$booting[$plugin] = true;

        try {
            $kernel = new static(new ContainerFactory(static::builder(), static::facadeBase()));
            $kernel->boot();
        } catch (Throwable $throwable) {
            $failure = $throwable instanceof KernelBootException ? $throwable : new KernelBootException($plugin, $throwable);
            self::$failedBoots[$plugin] = $failure;

            throw $failure;
        } finally {
            unset(self::$booting[$plugin]);
        }

        return self::$instances[$plugin] = $kernel;
    }

    /**
     * @return class-string<self>
     */
    private static function pluginClass(): string
    {
        if (static::class === self::class) {
            throw new LogicException(sprintf(
                "Call the plugin's own Kernel class, not %s: each plugin keeps its own kernel.",
                self::class,
            ));
        }

        return static::class;
    }

    /**
     * @param class-string<self> $plugin
     */
    private static function context(string $plugin): MoodleHostContext
    {
        return self::$components[$plugin] ??= MoodleHostContext::fromComponent($plugin::componentName());
    }

    /**
     * Handle a request as the serving plugin's host entry (main request)
     * or as a sub-request, and register the termination with Moodle.
     */
    private static function serve(Request $request, bool $entryPoint): Response
    {
        try {
            $instance = self::instance();
        } catch (KernelBootException $kernelBootException) {
            return self::unavailable($kernelBootException, $request);
        }

        $httpKernel = self::httpKernel();
        $logger = static::errorLogger();
        $isEntry = $instance->takesEntry($entryPoint);

        // The framework's RequestSessionListener attaches this plugin's own
        // session to the main request and to a sub-request alike, and only
        // while Moodle's session is open.
        if ($isEntry) {
            self::registerShutdownGuard();
        }

        $response = $httpKernel->handle($request, $isEntry ? HttpKernelInterface::MAIN_REQUEST : HttpKernelInterface::SUB_REQUEST);

        if (!$isEntry) {
            // The framework's listener that marks a response private when it
            // used the session or took a verifier token runs on the main
            // request only (FW-016). A sub-request, of another plugin or of a
            // request no plugin serves, gets the same rule here.
            (new SessionCacheControlListener())(new ResponseEvent($httpKernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));
        }

        core_shutdown_manager::register_function(
            static function () use ($httpKernel, $request, $response, $logger): void {
                self::terminate($httpKernel, $request, $response, $logger);
            },
        );

        return $response;
    }

    /**
     * The answer of a plugin that did not start: 503, and nothing about the
     * cause, which goes to the log.
     */
    private static function unavailable(KernelBootException $exception, Request $request): Response
    {
        HostCallback::report($exception, null, 'The kernel of {kernel} failed to boot; the page answered 503.');

        $server = $request->server->all();
        $isPage = !FatalErrorHandler::serverWantsJson($server) && (isset($server['HTTP_X_INERTIA']) || str_contains(strtolower((string) ($server['HTTP_ACCEPT'] ?? '')), 'text/html'));

        // The envelope of every other failure.
        $response = !$isPage
            ? new JsonResponse(['success' => false, 'error' => ErrorCode::SERVER_ERROR, 'message' => 'Service Unavailable'])
            : new Response('<!doctype html><meta charset="UTF-8"><title>503 — Service Unavailable</title><h1>Service Unavailable</h1><p>Try again in a few minutes.</p>');
        $response->setStatusCode(Response::HTTP_SERVICE_UNAVAILABLE);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Retry-After', '300');

        return $response;
    }

    private static function httpKernel(): HttpKernelInterface
    {
        $kernel = static::get(HttpKernelFactory::KERNEL_ID);

        if (!$kernel instanceof HttpKernelInterface) {
            throw new LogicException(sprintf('The "%s" service of %s is not an HTTP kernel.', HttpKernelFactory::KERNEL_ID, static::class));
        }

        return $kernel;
    }

    /**
     * `HttpKernel::terminate()` rethrows, and the response is already out:
     * the failure is logged and ends here.
     */
    private static function terminate(HttpKernelInterface $kernel, Request $request, Response $response, LoggerInterface $logger): void
    {
        if (!$kernel instanceof TerminableInterface) {
            return;
        }

        try {
            $kernel->terminate($request, $response);
        } catch (Throwable $throwable) {
            $logger->error('The termination of the response failed: {message}', [
                'message' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);
        }
    }

    /**
     * Whether this call is the host entry: the first one of the serving
     * plugin, through `handle()` or `handleReturning()` on its own entry
     * script, or through `handleRequest()` on `r.php` after the bridge's claim.
     */
    private function takesEntry(bool $entryPoint): bool
    {
        if ($this->entryTaken || (!$entryPoint && !self::runsNativeRouter()) || !$this->servesThisRequest()) {
            return false;
        }

        return $this->entryTaken = true;
    }

    /**
     * Whether this plugin serves the request Moodle received. It reads no
     * kernel. Only a positive answer is recorded, once; a negative one is
     * asked again, because the answer depends on the script alone.
     */
    private function servesThisRequest(): bool
    {
        $plugin = self::pluginClass();

        if (self::$servingPlugin !== null) {
            return self::$servingPlugin === $plugin;
        }

        $owner = $this->scriptComponent();

        if ($owner === null || self::runsNativeRouter()) {
            return false;
        }

        if ($owner !== self::context($plugin)->componentName() && !\in_array($owner, static::modulePlugins(), true)) {
            return false;
        }

        self::$servingPlugin = $plugin;

        return true;
    }

    /**
     * The component that owns the running script: the deepest plugin
     * directory that contains its real path, compared on a directory boundary.
     */
    private function scriptComponent(): ?string
    {
        $script = self::realScript();

        if ($script === null || !class_exists(core_component::class)) {
            return null;
        }

        $owner = null;
        $depth = -1;

        foreach (array_keys(core_component::get_plugin_types()) as $type) {
            foreach (core_component::get_plugin_list($type) as $name => $directory) {
                $real = realpath($directory);

                if ($real === false || ($script !== $real && !str_starts_with($script, $real . \DIRECTORY_SEPARATOR))) {
                    continue;
                }

                if (\strlen($real) > $depth) {
                    $depth = \strlen($real);
                    $owner = $type . '_' . $name;
                }
            }
        }

        return $owner;
    }

    /**
     * Whether the running script is Moodle's `r.php` (5.1 and newer), where
     * the serving plugin is only known once the bridge reaches a route.
     */
    private static function runsNativeRouter(): bool
    {
        global $CFG;

        $script = self::realScript();

        if ($script === null || !isset($CFG->dirroot) || !\is_string($CFG->dirroot)) {
            return false;
        }

        $router = realpath($CFG->dirroot . '/r.php');

        return $router !== false && $router === $script;
    }

    private static function realScript(): ?string
    {
        $script = $_SERVER['SCRIPT_FILENAME'] ?? null;

        if (!\is_string($script) || $script === '') {
            return null;
        }

        $real = realpath($script);

        return $real === false ? null : $real;
    }

    /**
     * The serving plugin's entry registers the framework's fatal-error
     * handler and shutdown cleanup, once per process.
     */
    private static function registerShutdownGuard(): void
    {
        if (self::$shutdownGuardRegistered) {
            return;
        }

        self::$shutdownGuardRegistered = true;

        $logger = static::errorLogger();

        (new FatalErrorHandler($logger, null, MoodleContainerCache::debug()))->register();
        (new ShutdownCleanup($logger))->register();
    }

    private function boot(): void
    {
        $modelBase = static::modelBase();

        try {
            MoodleEnvironmentHint::report();
            $this->assertOwnModelSlot($modelBase);
            $this->assertOwnFacadeSlot(static::facadeBase());

            $this->router = new MoodleRouter(static::component()->componentName());
            $container = $this->factory->build($this->router);
            $this->container = $container;
            $this->assertFacadeBaseParameter($container, static::facadeBase());
            self::logLeftOut($container);
            self::warnOfReportsWithoutDestination($container);
            self::markNewVersion($container);

            $this->bindModelSlot($modelBase, $container);
            $this->bootModules($container);
            $this->checkLibraryVersions($container);
        } catch (Throwable $throwable) {
            $this->factory->reset();
            $this->unbindModelSlot();
            $this->container = null;

            throw $throwable;
        }
    }

    /**
     * One line that names what production left out, written by the boot that
     * compiled: a later boot from the dump repeats nothing.
     */
    private static function logLeftOut(ContainerInterface $container): void
    {
        if (!$container instanceof ContainerBuilder || !$container->hasParameter(MoodleLeftOutPass::PARAMETER)) {
            return;
        }

        $classes = $container->getParameter(MoodleLeftOutPass::PARAMETER);

        if (\is_array($classes) && $classes !== []) {
            self::errorLoggerOf($container)->warning('[boot] Left out in production, by #[When] or #[WhenNot]: {classes}', ['classes' => implode(', ', $classes)]);
        }
    }

    /**
     * As the line above, once for each compile.
     */
    private static function warnOfReportsWithoutDestination(ContainerInterface $container): void
    {
        $reports = $container instanceof ContainerBuilder && $container->has(ErrorReports::class) ? $container->get(ErrorReports::class) : null;

        if ($reports instanceof ErrorReports) {
            $reports->warnWithoutDestination();
        }
    }

    /**
     * The line `version_started`, once for each version of the plugin. The last
     * one is a setting of the plugin: every server of the site reads it, and it
     * stays when somebody purges the caches. A plugin whose version is not known has
     * no mark, and neither has one whose version on the disk Moodle did not install:
     * one that waits for its upgrade, or that was uninstalled and whose folder is still there.
     */
    private static function markNewVersion(ContainerInterface $container): void
    {
        // Moodle fails a test of the plugin that changes the database with no notice.
        if (!$container instanceof SymfonyContainerInterface || !$container->hasParameter(LogTrace::VERSION_PARAMETER) || self::flag('PHPUNIT_TEST')) {
            return;
        }

        $version = $container->getParameter(LogTrace::VERSION_PARAMETER);
        $component = static::component()->componentName();

        if (!\is_string($version) || $version === LogTrace::UNKNOWN) {
            return;
        }

        try {
            // The version of the lines may be one that the plugin declares, so what
            // Moodle installed is compared with the file. It is read only when there is a mark to make.
            if (get_config($component, self::STARTED_VERSION) === $version || (string) get_config($component, 'version') !== MoodleContainerCache::diskVersion($component)) {
                return;
            }

            set_config(self::STARTED_VERSION, $version, $component);
        } catch (Throwable) {
            // A mark that cannot be kept would come back at each start. A folder with no version.php has none.
            return;
        }

        self::errorLoggerOf($container)->warning('version_started');
    }

    /**
     * Run the framework's library version guard over the vendor directory
     * that serves the plugin: its own `vendor/` for a ZIP install, the root
     * vendor directory for a Composer install at the Moodle root
     * ({@see PluginVendorDirectory}). A mismatch is reported, never repaired, and nothing the guard
     * does stops the plugin.
     */
    private function checkLibraryVersions(ContainerInterface $container): void
    {
        $guard = $container->get(LibraryVersionGuard::class);

        if (!$guard instanceof LibraryVersionGuard) {
            throw new LogicException(sprintf('The "%s" service of %s is not the framework\'s guard.', LibraryVersionGuard::class, static::class));
        }

        $component = static::component();

        try {
            $guard->check($component->componentName(), PluginVendorDirectory::of($component->basePath()));
        } catch (Throwable $throwable) {
            static::errorLogger()->warning('The library version guard of {kernel} failed: {message}', [
                'kernel' => static::class,
                'message' => $throwable->getMessage(),
                'exception' => $throwable,
            ]);
        }
    }

    /**
     * @param class-string<Model> $modelBase
     */
    private function bindModelSlot(string $modelBase, ContainerInterface $container): void
    {
        // MoodleBootstrap binds the connection as a host entry; a composition
        // without the bootstrap may bind none.
        if ($container->has(ConnectionAdapterInterface::class)) {
            $connection = $container->get(ConnectionAdapterInterface::class);

            if (!$connection instanceof ConnectionAdapterInterface) {
                throw new LogicException(sprintf('The "%s" service of %s is not a connection adapter.', ConnectionAdapterInterface::class, static::class));
            }

            $modelBase::setConnection($connection);
        }

        $modelBase::setCastResolver($container);

        if ($container->has(EventDispatcherRegistrar::SERVICE_ID)) {
            $dispatcher = $container->get(EventDispatcherRegistrar::SERVICE_ID);

            if ($dispatcher instanceof EventDispatcherInterface) {
                $modelBase::setEventDispatcher($dispatcher);
            }
        }
    }

    private static function flag(string $constant): bool
    {
        return \defined($constant) && \constant($constant) === true;
    }

    private function unbindModelSlot(): void
    {
        $modelBase = static::modelBase();
        $modelBase::resetSlot();
    }

    private function bootModules(ContainerInterface $container): void
    {
        $modules = static::modules($container);

        if ($modules === []) {
            return;
        }

        $policy = $container->has(BootFailurePolicyInterface::class) ? $container->get(BootFailurePolicyInterface::class) : null;

        if (!$policy instanceof BootFailurePolicyInterface) {
            $policy = new BootIsolateFailurePolicy(self::errorLoggerOf($container), self::modulesOfOthers($modules));
        }

        $modules = self::modulesThatAreOn($modules, $container, $policy);

        $runner = new FrameworkContainerFactory($policy);
        $runner->bootModules($runner->registerModules($modules, $container));
    }

    /**
     * Without the ones whose `isEnabled()` is false and the ones that need them.
     * The boot that compiled says which, and why; a later one from the dump
     * repeats nothing.
     *
     * @param list<ModuleInterface> $modules
     *
     * @return list<ModuleInterface>
     */
    private static function modulesThatAreOn(array $modules, ContainerInterface $container, BootFailurePolicyInterface $policy): array
    {
        $off = [];
        $listed = array_map(ModuleLoader::nameOf(...), $modules);

        foreach ($modules as $module) {
            try {
                $missing = array_diff($module->getDependencies(), $listed);

                if ($missing !== []) {
                    throw new LogicException(\sprintf('The module "%s" depends on "%s", which no listed module provides.', ModuleLoader::nameOf($module), implode('", "', $missing)));
                }

                if (!$module->isEnabled()) {
                    $off[ModuleLoader::nameOf($module)] = $module instanceof AbstractModule ? $module->whyDisabled() : 'its isEnabled() answers false';
                }
            } catch (Throwable $throwable) {
                // The plugin decides, as when the module fails in register().
                $policy->handle($module, $throwable);
                $off[ModuleLoader::nameOf($module)] = 'it failed';
            }
        }

        // The list has no order to count on, so it is read until nothing changes.
        do {
            $known = \count($off);

            foreach ($modules as $module) {
                $missing = array_values(array_intersect($module->getDependencies(), array_keys($off)));

                if ($missing !== []) {
                    $off[ModuleLoader::nameOf($module)] ??= \sprintf('it needs "%s", which is off', implode('", "', $missing));
                }
            }
        } while (\count($off) > $known);

        if ($off !== [] && $container instanceof ContainerBuilder) {
            self::errorLoggerOf($container)->warning('[boot] Modules that are off: {modules}', [
                'modules' => implode('; ', array_map(static fn (string $name, string $why): string => $name . ' (' . $why . ')', array_keys($off), $off)),
            ]);
        }

        return array_values(array_filter($modules, static fn (ModuleInterface $module): bool => !isset($off[ModuleLoader::nameOf($module)])));
    }

    /**
     * The modules whose class is of another plugin of the site: Moodle finds a
     * class by its first namespace, the component. The plugin's own classes
     * and those of its libraries are of the application.
     *
     * @param list<ModuleInterface> $modules
     *
     * @return list<class-string<ModuleInterface>>
     */
    private static function modulesOfOthers(array $modules): array
    {
        $own = static::component()->componentName();
        $others = [];

        foreach ($modules as $module) {
            $component = explode('\\', $module::class, 2)[0];

            if ($component !== $own && !\in_array(core_component::get_component_directory($component), [null, ''], true)) {
                $others[] = $module::class;
            }
        }

        return $others;
    }

    private function callbackRequest(): Request
    {
        global $USER;

        $userId = isset($USER->id) ? (int) $USER->id : 0;

        if ($this->callbackRequest === null || $this->callbackRequest[0] !== $userId) {
            $this->callbackRequest = [$userId, static::request()];
        }

        return $this->callbackRequest[1];
    }

    /**
     * The plugin's facade base declares its own slot: `slotOf()` answers the
     * base itself, never the default slot of the standalone runtime.
     *
     * @param class-string $facadeBase
     */
    private function assertOwnFacadeSlot(string $facadeBase): void
    {
        $slot = is_a($facadeBase, AbstractFacade::class, true) ? AbstractFacade::slotOf($facadeBase) : null;

        if ($slot !== $facadeBase || $slot === AbstractFacade::class) {
            throw new LogicException(sprintf(
                'The facade base %s of %s must extend %s and declare its own facadeSlot(), which returns the base itself, not the default slot; its slot is %s.',
                $facadeBase,
                static::class,
                AbstractFacade::class,
                $slot ?? 'none',
            ));
        }
    }

    /**
     * The container was built with the plugin's facade base as
     * `middag.facade_base`, which `MoodleBootstrap(facadeBase:)` sets, so the
     * framework's FacadeSwapPass refused at compile time a facade on the
     * default slot or on another plugin's (MDL-026). A composition that left
     * `facadeBase:` out, or named another base, fails the boot instead of
     * running unchecked.
     *
     * @param class-string $facadeBase
     */
    private function assertFacadeBaseParameter(ContainerInterface $container, string $facadeBase): void
    {
        if (!$container instanceof SymfonyContainerInterface) {
            throw new LogicException(sprintf(
                'The builder of %s returned a %s; the kernel needs the Symfony container MoodleBootstrap configures, which carries the facade base as %s.',
                static::class,
                get_debug_type($container),
                FacadeSwapPass::FACADE_BASE_PARAMETER,
            ));
        }

        $set = $container->hasParameter(FacadeSwapPass::FACADE_BASE_PARAMETER)
            ? $container->getParameter(FacadeSwapPass::FACADE_BASE_PARAMETER)
            : null;

        if ($set !== $facadeBase) {
            throw new LogicException(sprintf(
                'The container of %s was built without its facade base %s as %s; pass facadeBase: %s::class to MoodleBootstrap.',
                static::class,
                $facadeBase,
                FacadeSwapPass::FACADE_BASE_PARAMETER,
                $facadeBase,
            ));
        }
    }

    /**
     * The plugin's Model base extends the framework's Model and uses the
     * slot trait itself, so the plugin keeps its models in its own slot.
     *
     * @param class-string<Model> $modelBase
     */
    private function assertOwnModelSlot(string $modelBase): void
    {
        if (!is_subclass_of($modelBase, Model::class) || !\in_array(OwnsModelSlot::class, class_uses($modelBase), true)) {
            throw new LogicException(sprintf(
                'The Model base %s of %s does not use %s itself: a plugin keeps its models in its own slot.',
                $modelBase,
                static::class,
                OwnsModelSlot::class,
            ));
        }
    }
}
