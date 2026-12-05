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
use LogicException;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\HostKernelInterface;
use Middag\Framework\Kernel\Contract\ModuleInterface;
use Middag\Framework\Kernel\Facade\AbstractFacade;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Facade\FacadeSwapRegistry;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;
use Middag\Moodle\Exception\KernelBootException;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Logging\MoodleLogger;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Throwable;

/**
 * The base kernel of every product.
 *
 * A product declares `final class Kernel extends \Middag\Moodle\Runtime\Kernel`
 * and names its component, its facade base, its Model base and its builder.
 * Every public method is static and reaches the instance of `static::class`:
 * two products are two classes, so they hold two instances, two containers,
 * two facade slots and two Model slots, and a callback reaches only its own
 * product's kernel. A static call on this base class throws.
 *
 * Services are private by default. {@see get()} reads only the ids the
 * framework's {@see HostVisibilityPass} made public: facade accessors and the
 * ids tagged `middag.host_entry`.
 *
 * @api
 */
abstract class Kernel implements HostKernelInterface
{
    /** @var array<class-string<self>, self> the booted kernel of each product */
    private static array $instances = [];

    /** @var array<class-string<self>, MoodleHostContext> the component context of each product, built without a boot */
    private static array $components = [];

    /** @var array<class-string<self>, true> the products whose kernel is booting */
    private static array $booting = [];

    /** @var array<class-string<self>, KernelBootException> the boot failure of each product, kept for the process */
    private static array $failedBoots = [];

    private ?ContainerInterface $container = null;

    private ?RouterInterface $router = null;

    /** @var null|array{0: int, 1: Request} the request built for callbacks outside the kernel, with the user it was built for */
    private ?array $callbackRequest = null;

    final private function __construct(
        private readonly ContainerFactory $factory,
    ) {}

    /**
     * Boot this product's kernel. Nothing happens once it is booted.
     */
    public static function init(): void
    {
        self::instance();
    }

    public static function container(): ContainerInterface
    {
        $instance = self::instance();

        return $instance->container ?? throw new LogicException(sprintf('The kernel of %s holds no container.', static::class));
    }

    /**
     * The product's component context. It never boots the kernel.
     */
    public static function component(): HostComponentContextInterface
    {
        return self::context(self::productClass());
    }

    /**
     * Read a public service of this product's container.
     *
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : object)
     *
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

        $service = $container->get($id);

        if (!\is_object($service)) {
            throw new LogicException(sprintf('The service "%s" of %s is not an object.', $id, static::class));
        }

        return $service;
    }

    /**
     * Decide the access of an action for a callback that runs outside the kernel.
     *
     * The requirements come from the framework's reader and the decision from
     * the product's own gate. While the kernel handles a request, the main
     * request decides; otherwise one request built by {@see request()} is
     * pushed onto the request stack and popped in `finally`, and it is kept
     * with the user it was built for, so the login check runs once per user.
     *
     * @param class-string $class
     */
    public static function decideForAction(string $class, string $method): AccessOutcome
    {
        $instance = self::instance();
        $reader = static::get(AccessRequirementReader::class);
        $gate = static::get(AccessGate::class);
        $stack = static::get(HttpKernelFactory::REQUEST_STACK_ID);

        if (!$stack instanceof RequestStack) {
            throw new LogicException(sprintf('The "%s" service of %s is not a request stack.', HttpKernelFactory::REQUEST_STACK_ID, static::class));
        }

        $requirements = $reader->forAction($class, $method);
        $main = $stack->getMainRequest();

        if ($main instanceof Request) {
            return $gate->decide($requirements, $main);
        }

        $request = $instance->callbackRequest();
        $stack->push($request);

        try {
            return $gate->decide($requirements, $request);
        } finally {
            $stack->pop();
        }
    }

    /**
     * Build the request of a callback from the PHP globals, with the host,
     * port and scheme of `$CFG->wwwroot` instead of the `Host` header. It
     * never boots the kernel.
     */
    public static function request(?string $baseUrl = null): Request
    {
        self::productClass();

        global $CFG;

        $request = Request::createFromGlobals();
        $server = $request->server->all();
        $wwwroot = isset($CFG->wwwroot) && \is_string($CFG->wwwroot) ? parse_url($CFG->wwwroot) : false;

        if (\is_array($wwwroot) && isset($wwwroot['host'])) {
            $secure = ($wwwroot['scheme'] ?? 'http') === 'https';
            $port = $wwwroot['port'] ?? ($secure ? 443 : 80);
            $server['HTTP_HOST'] = $wwwroot['host'] . (isset($wwwroot['port']) ? ':' . $wwwroot['port'] : '');
            $server['SERVER_NAME'] = $wwwroot['host'];
            $server['SERVER_PORT'] = $port;
            $server['HTTPS'] = $secure ? 'on' : 'off';
        }

        if ($baseUrl !== null) {
            $server['SCRIPT_NAME'] = $baseUrl;
            $server['PHP_SELF'] = $baseUrl;
            $server['SCRIPT_FILENAME'] = basename($baseUrl);
        }

        return $request->duplicate(server: $server);
    }

    /**
     * Dispatch an event through this product's dispatcher, with the Symfony
     * signature. An exception of a listener is not wrapped.
     */
    public static function dispatch(object $event, ?string $eventName = null): object
    {
        $container = static::container();

        if (!$container->has(EventDispatcherRegistrar::SERVICE_ID)) {
            throw new LogicException(sprintf(
                'The container of %s has no "%s" service: the composition root must call KernelPasses::register(), which runs %s, before the compile.',
                static::class,
                EventDispatcherRegistrar::SERVICE_ID,
                EventDispatcherRegistrar::class,
            ));
        }

        $dispatcher = $container->get(EventDispatcherRegistrar::SERVICE_ID);

        if ($dispatcher instanceof \Symfony\Contracts\EventDispatcher\EventDispatcherInterface) {
            return $dispatcher->dispatch($event, $eventName);
        }

        if ($dispatcher instanceof EventDispatcherInterface) {
            return $dispatcher->dispatch($event);
        }

        throw new LogicException(sprintf('The "%s" service of %s is not an event dispatcher.', EventDispatcherRegistrar::SERVICE_ID, static::class));
    }

    /**
     * Rebind a facade accessor for the resolutions after this call: the
     * facade root, {@see get()} and an action argument. An object built
     * before the swap keeps the original.
     */
    public static function swap(string $id, object $instance): void
    {
        $product = self::productClass();
        $kernel = self::$instances[$product] ?? throw new LogicException(sprintf(
            'Cannot swap "%s" before the kernel of %s is booted.',
            $id,
            $product,
        ));

        $registry = $kernel->container?->has(FacadeSwapPass::REGISTRY_ID) === true
            ? $kernel->container->get(FacadeSwapPass::REGISTRY_ID)
            : null;

        if (!$registry instanceof FacadeSwapRegistry) {
            throw new LogicException(sprintf('The container of %s was compiled without %s::register().', $product, FacadeSwapPass::class));
        }

        $registry->swap($id, $instance);

        $facadeBase = static::facadeBase();
        $facadeBase::clearResolvedInstance($id);
    }

    /**
     * Forget every product's kernel. Only a test may call it.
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
    }

    /**
     * Handle the request of the PHP globals and send the response.
     */
    public static function handle(?string $baseUrl = null): void
    {
        $request = static::request($baseUrl);
        $response = static::handleRequest($request);
        $response->send();

        $kernel = static::get(HttpKernelFactory::KERNEL_ID);

        if ($kernel instanceof TerminableInterface) {
            $kernel->terminate($request, $response);
        }
    }

    /**
     * Handle the request of the PHP globals and return the response.
     */
    public static function handleReturning(?string $baseUrl = null): Response
    {
        return static::handleRequest(static::request($baseUrl));
    }

    /**
     * Handle a request through this product's HTTP kernel.
     */
    public static function handleRequest(Request $request): Response
    {
        $kernel = static::get(HttpKernelFactory::KERNEL_ID);

        if (!$kernel instanceof HttpKernelInterface) {
            throw new LogicException(sprintf('The "%s" service of %s is not an HTTP kernel.', HttpKernelFactory::KERNEL_ID, static::class));
        }

        return $kernel->handle($request);
    }

    /**
     * The router this product's kernel built at boot.
     */
    public static function routing(): RouterInterface
    {
        $instance = self::instance();

        return $instance->router ?? throw new LogicException(sprintf('The kernel of %s holds no router.', static::class));
    }

    /**
     * The error logger of this product. It never boots: before a boot, or
     * when the container binds `MoodleLogger`, it is the `error_log()` logger.
     */
    public static function errorLogger(): LoggerInterface
    {
        $kernel = self::$instances[self::productClass()] ?? null;
        $container = $kernel?->container;

        if ($container instanceof ContainerInterface && $container->has(LoggerInterface::class)) {
            $logger = $container->get(LoggerInterface::class);

            if ($logger instanceof LoggerInterface && !$logger instanceof MoodleLogger) {
                return $logger;
            }
        }

        return new ErrorLogLogger();
    }

    /** The product's frankenstyle component, such as `local_example`. */
    abstract protected static function componentName(): string;

    /**
     * The product's facade base. It declares its own `facadeSlot()`.
     *
     * @return class-string<AbstractFacade>
     */
    abstract protected static function facadeBase(): string;

    /**
     * The product's Model base. It uses `OwnsModelSlot` itself.
     *
     * @return class-string<Model>
     */
    abstract protected static function modelBase(): string;

    /**
     * The composition root's builder: `Closure(RouterInterface): ContainerInterface`.
     */
    abstract protected static function builder(): Closure;

    /**
     * The product's module plugins, read without a boot.
     *
     * @return list<string>
     */
    protected static function modulePlugins(): array
    {
        return [];
    }

    /**
     * The product's modules, read from its compiled container. Each runs
     * `register()` and then `boot()` after the slots are bound.
     *
     * @return list<ModuleInterface>
     */
    protected static function modules(ContainerInterface $container): array
    {
        return [];
    }

    /**
     * The booted kernel of `static::class`; the first call boots it.
     */
    private static function instance(): self
    {
        $product = self::productClass();

        if (isset(self::$instances[$product])) {
            return self::$instances[$product];
        }

        if (isset(self::$failedBoots[$product])) {
            $failure = self::$failedBoots[$product];
            $failure->markRepeated();

            throw $failure;
        }

        if (isset(self::$booting[$product])) {
            throw new LogicException(sprintf(
                'The kernel of %s is still booting: a call reached it from its own boot (a module boot(), an observer or a DI export factory).',
                $product,
            ));
        }

        self::$booting[$product] = true;

        try {
            $kernel = new static(new ContainerFactory(static::builder(), static::facadeBase()));
            $kernel->boot();
        } catch (Throwable $throwable) {
            $failure = $throwable instanceof KernelBootException ? $throwable : new KernelBootException($product, $throwable);
            self::$failedBoots[$product] = $failure;

            throw $failure;
        } finally {
            unset(self::$booting[$product]);
        }

        return self::$instances[$product] = $kernel;
    }

    /**
     * @return class-string<self>
     */
    private static function productClass(): string
    {
        if (static::class === self::class) {
            throw new LogicException(sprintf(
                "Call the product's own Kernel class, not %s: each product keeps its own kernel.",
                self::class,
            ));
        }

        return static::class;
    }

    /**
     * @param class-string<self> $product
     */
    private static function context(string $product): MoodleHostContext
    {
        return self::$components[$product] ??= MoodleHostContext::fromComponent($product::componentName());
    }

    private function boot(): void
    {
        $facadeBase = static::facadeBase();
        $modelBase = static::modelBase();

        try {
            $this->assertOwnFacadeSlot($facadeBase);
            $this->assertOwnModelSlot($modelBase);

            $this->router = new MoodleRouter(static::component()->componentName());
            $this->container = $this->factory->build($this->router);

            $this->bindModelSlot($modelBase, $this->container);
            $this->bootModules($this->container);
        } catch (Throwable $throwable) {
            $this->factory->reset();
            $this->unbindModelSlot();
            $this->container = null;

            throw $throwable;
        }
    }

    /**
     * @param class-string<Model> $modelBase
     */
    private function bindModelSlot(string $modelBase, ContainerInterface $container): void
    {
        if ($container->has(ConnectionAdapterInterface::class)) {
            $connection = $container->get(ConnectionAdapterInterface::class);

            if ($connection instanceof ConnectionAdapterInterface) {
                $modelBase::setConnection($connection);
            }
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

        foreach ($modules as $module) {
            $module->register($container);
        }

        foreach ($modules as $module) {
            $module->boot();
        }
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
     * @param class-string<AbstractFacade> $facadeBase
     */
    private function assertOwnFacadeSlot(string $facadeBase): void
    {
        if (!is_subclass_of($facadeBase, AbstractFacade::class)
            || (new ReflectionMethod($facadeBase, 'facadeSlot'))->getDeclaringClass()->getName() === AbstractFacade::class) {
            throw new LogicException(sprintf(
                'The facade base %s of %s does not declare its own facadeSlot(): a product keeps its facades in its own slot.',
                $facadeBase,
                static::class,
            ));
        }
    }

    /**
     * @param class-string<Model> $modelBase
     */
    private function assertOwnModelSlot(string $modelBase): void
    {
        if (!is_subclass_of($modelBase, Model::class) || !\in_array(OwnsModelSlot::class, class_uses($modelBase), true)) {
            throw new LogicException(sprintf(
                'The Model base %s of %s does not use %s itself: a product keeps its models in its own slot.',
                $modelBase,
                static::class,
                OwnsModelSlot::class,
            ));
        }
    }
}
