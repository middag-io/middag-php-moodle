<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session\Fixture;

use Closure;
use Middag\Framework\Http\Inertia\InertiaManager;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * A product kernel with the Moodle session its bootstrap defines, serving the
 * routes of {@see SessionController} as the main request of its plugin entry,
 * inside an open Moodle session.
 *
 * @internal
 */
abstract class SessionEntryTestCase extends EntryTestCase
{
    use MoodleSessionGlobals;

    /** Route name to path and action of {@see SessionController}. */
    protected const array SESSION_ROUTES = [
        'write' => '/write',
        'plain' => '/plain',
        'optOut' => '/opt-out',
        'sesskey' => '/sesskey',
        'flash' => '/flash',
        'page' => '/page',
        'redirect' => '/redirect',
        'error' => '/error',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->openMoodleSession();
        SessionController::$seen = [];
        InertiaManager::flush();
        self::installSessionProduct(ProductAKernel::class, 'local_producta');
    }

    protected function tearDown(): void
    {
        InertiaManager::flush();
        $this->restoreMoodleSession();
        $_COOKIE = [];

        parent::tearDown();
    }

    /**
     * @param class-string<Kernel>                 $kernel
     * @param null|Closure(ContainerBuilder): void $extra
     */
    protected static function installSessionProduct(string $kernel, string $component, ?Closure $extra = null): void
    {
        $routes = [];

        foreach (self::SESSION_ROUTES as $action => $path) {
            $routes['session_' . $action] = [$path, [SessionController::class, $action]];
        }

        EntryComposition::install(
            $kernel,
            $component,
            static function (ContainerBuilder $builder) use ($extra): void {
                $builder->register(SessionController::class, SessionController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');

                if ($extra instanceof Closure) {
                    $extra($builder);
                }
            },
            routes: $routes,
            hostSession: true,
        );
    }

    /**
     * Serve `$path` as the main request of `local_producta`'s entry, with the
     * browser's session cookie unless `$cookies` says otherwise.
     *
     * Each call is a new page: the kernels of the previous one are reset (one
     * main request per process), and the shared props start empty, as the
     * framework's Inertia request listener leaves them on a main request.
     * `$_SESSION` and Moodle's globals carry over, as Moodle's session does.
     *
     * @param array<string, string> $cookies
     */
    protected function serveMain(string $path, array $cookies = ['PHPSESSID' => 'moodle-sid']): Response
    {
        Kernel::resetAll();
        InertiaManager::flush();
        $this->runAsProductA($path);
        $_COOKIE = $cookies;

        return ProductAKernel::handleReturning('/local/producta/index.php');
    }
}
