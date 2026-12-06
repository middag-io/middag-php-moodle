<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Security\Fixture;

use Closure;
use Middag\Framework\Http\DependencyInjection\CsrfServices;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Framework\Http\Session\SessionCacheControlListener;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use webservice;

/**
 * A product (`local_producta`) whose routes carry each access declaration,
 * served through the kernel's plugin entry with the Moodle ports that
 * `MoodleBootstrap` binds. The test stands in for the session composition: it
 * registers the framework's CSRF token share and cookie listeners and the
 * session cache-control listener.
 *
 * @internal
 */
abstract class AccessTestCase extends EntryTestCase
{
    protected const string ENTRY = '/local/producta/index.php';

    protected const string SESSKEY = 'sesskey000';

    /** @var array<string, array{0: string, 1: array{0: class-string, 1: string}}> */
    private const array ROUTES = [
        'page_undeclared' => ['/page/undeclared', [AccessPageController::class, 'undeclared']],
        'page_secured' => ['/page/secured', [AccessPageController::class, 'secured']],
        'page_manage' => ['/page/manage', [AccessPageController::class, 'manage']],
        'page_open' => ['/page/open', [AccessPageController::class, 'open']],
        'page_open_opt_out' => ['/page/open-opt-out', [AccessPageController::class, 'openOptOut']],
        'page_neutral' => ['/page/neutral', [AccessPageController::class, 'neutral']],
        'page_mutate' => ['/page/mutate', [AccessPageController::class, 'mutate']],
        'page_cached' => ['/page/cached', [AccessPageController::class, 'cached']],
        'page_opt_out_header' => ['/page/opt-out-header', [AccessPageController::class, 'optOutHeader']],
        'page_broken' => ['/page/broken', [AccessPageController::class, 'broken']],
        'api_undeclared' => ['/api/undeclared', [AccessApiController::class, 'undeclared']],
        'api_hook' => ['/api/hook', [AccessApiController::class, 'hook']],
        'api_receive' => ['/api/receive', [AccessApiController::class, 'receive']],
        'api_orders' => ['/api/orders', [AccessApiController::class, 'orders']],
    ];

    /** @var array<string, mixed> */
    private array $savedMoodle = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['USER', 'SESSION'] as $name) {
            $this->savedMoodle[$name] = $GLOBALS[$name] ?? null;
        }

        $GLOBALS['USER'] = (object) ['id' => 7, 'auth' => 'manual'];
        $GLOBALS['SESSION'] = new stdClass();
        $GLOBALS['__middag_test_sesskey'] = self::SESSKEY;
        $GLOBALS['__middag_test_has_capability'] = true;
        AccessLog::$events = [];
        InertiaManager::flush();
        webservice::$handler = null;

        $this->install();
    }

    protected function tearDown(): void
    {
        foreach (['__middag_test_sesskey', '__middag_test_has_capability', '__middag_test_require_login', '__middag_test_require_login_calls', '__middag_test_require_login_refuses', '__middag_test_require_login_throws', '__middag_test_isguest', '__middag_test_token_seen', '__middag_test_session_user'] as $switch) {
            unset($GLOBALS[$switch]);
        }

        foreach ($this->savedMoodle as $name => $value) {
            $GLOBALS[$name] = $value;
        }

        global $CFG;
        unset($CFG->forcelogin, $CFG->sessioncookiepath);
        $CFG->wwwroot = 'https://moodle.example';
        webservice::$handler = null;
        InertiaManager::flush();

        parent::tearDown();
    }

    /**
     * Install the product; `$extra` changes the builder after the bootstrap.
     *
     * @param list<string>                         $tokenServices
     * @param null|Closure(ContainerBuilder): void $extra
     */
    protected function install(array $tokenServices = [], ?Closure $extra = null): void
    {
        $routes = [];

        foreach (self::ROUTES as $name => [$path, $controller]) {
            $routes[$name] = [$path, $controller];
        }

        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder) use ($tokenServices, $extra): void {
                $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)
                    ->setArguments([['orders.manage' => 'local/producta:manageorders']]);
                $builder->getDefinition(MoodleAuthenticator::class)->setArgument('$acceptedTokenServices', $tokenServices);

                foreach ([AccessPageController::class, AccessApiController::class] as $controller) {
                    $builder->register($controller, $controller)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
                }

                // The session composition's share, cookie and cache-control listeners.
                $builder->setAlias(SessionInterface::class, HttpKernelFactory::SESSION_ID);
                CsrfServices::register($builder);
                $builder->register('test.session_cache_control', SessionCacheControlListener::class)
                    ->addTag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'method' => '__invoke', 'priority' => -1000]);

                // A stand-in for the route middleware (just below its reserved 64) and the argument step.
                $builder->register('test.access_log', AccessLog::class)
                    ->addTag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER, 'method' => 'middleware', 'priority' => 63])
                    ->addTag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER_ARGUMENTS, 'method' => 'arguments']);

                if ($extra instanceof Closure) {
                    $extra($builder);
                }
            },
            routes: $routes,
            entryRoutes: false,
        );
    }

    /**
     * Serve `$path` through the plugin entry, as the browser would reach it.
     *
     * @param array<string, string> $headers
     * @param array<string, string> $post
     * @param array<string, string> $query
     */
    protected function serve(string $path, string $method = 'GET', array $headers = [], array $post = [], array $query = []): Response
    {
        $directory = $this->script->plugin('producta');
        $this->script->run($directory . '/index.php');
        $this->globalsFor(self::ENTRY, $path, $method);

        foreach ($headers as $name => $value) {
            $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $_POST = $post;
        $_GET = $query;
        $_SERVER['QUERY_STRING'] = http_build_query($query);

        if ($query !== []) {
            $_SERVER['REQUEST_URI'] .= '?' . $_SERVER['QUERY_STRING'];
        }

        if (isset($headers['Content-Type'])) {
            $_SERVER['CONTENT_TYPE'] = $headers['Content-Type'];
        }

        return ProductAKernel::handleReturning(self::ENTRY);
    }

    /**
     * Serve `$path` as the first request of a fresh process: the kernel is
     * rebuilt, so the request is the main request of the plugin entry.
     *
     * @param array<string, string> $headers
     * @param array<string, string> $post
     */
    protected function serveFresh(string $path, string $method = 'GET', array $headers = [], array $post = []): Response
    {
        ProductAKernel::resetAll();
        InertiaManager::flush();
        AccessLog::$events = [];

        return $this->serve($path, $method, $headers, $post);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function json(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }
}
