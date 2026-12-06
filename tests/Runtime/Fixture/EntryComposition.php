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
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\DependencyInjection\CsrfServices;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Http\Fixture\RecordingAuthenticator;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * A fixture product whose kernel serves the routes of {@see EntryController}.
 *
 * It is the composition root a plugin writes: the Moodle bootstrap, the
 * framework's kernel passes last, one compile. The product binds a recording
 * error logger and, unless the test asks for the Moodle session, a
 * mock-storage session, both public through the host entry tag, so a test
 * reads what the entry logged and what a sub-request carried.
 *
 * @internal
 */
final class EntryComposition
{
    /**
     * Route name to path and action; every route answers any method, and so
     * does its `/api` twin.
     */
    private const array ROUTES = [
        'hello' => ['/hello', 'hello'],
        'echo' => ['/echo', 'echo'],
        'nested' => ['/nested', 'nested'],
        'stream' => ['/stream', 'stream'],
        'file' => ['/file', 'file'],
        'redirect' => ['/redirect', 'redirect'],
        'fail' => ['/fail', 'fail'],
        'session' => ['/session', 'usesSession'],
        'token' => ['/token', 'takesToken'],
        'missing' => ['/missing', 'missing'],
        'listener_page' => ['/listener-page', 'inertia'],
    ];

    /**
     * Install the composition for a product kernel.
     *
     * @param class-string<Kernel>                                                                                               $kernel
     * @param null|Closure(ContainerBuilder): void                                                                               $extra       bindings before the kernel passes
     * @param null|bool                                                                                                          $debug       `kernel.debug` when set; null leaves the value the Moodle bootstrap reads
     * @param array<string, array{0: string, 1: array{0: class-string, 1: string}, 2?: array<string, string>, 3?: list<string>}> $routes      extra routes: name to path, controller, requirements and methods
     * @param bool                                                                                                               $entryRoutes whether the routes of {@see EntryController} are served too
     * @param bool                                                                                                               $hostSession whether the product keeps the Moodle session the bootstrap defines, instead of a mock-storage session
     */
    public static function install(string $kernel, string $component, ?Closure $extra = null, ?bool $debug = null, array $routes = [], bool $entryRoutes = true, bool $hostSession = false): void
    {
        FixtureComposition::$builders[$kernel] = static function (RouterInterface $router) use ($component, $extra, $debug, $routes, $entryRoutes, $hostSession): ContainerBuilder {
            $collection = new RouteCollection();

            // The plugin entry matches the plain path, the native router bridge /api/<path>.
            foreach ($entryRoutes ? self::ROUTES : [] as $name => [$path, $action]) {
                $collection->add($name, new Route($path, ['_controller' => [EntryController::class, $action]]));
                $collection->add('api_' . $name, new Route('/api' . $path, ['_controller' => [EntryController::class, $action]]));
            }

            foreach ($routes as $name => $definition) {
                $collection->add($name, new Route($definition[0], ['_controller' => $definition[1]], $definition[2] ?? [], [], '', [], $definition[3] ?? []));
            }

            $builder = FixtureComposition::compile($component, static function (ContainerBuilder $builder) use ($extra, $debug, $hostSession): void {
                if ($debug !== null) {
                    $builder->setParameter('kernel.debug', $debug);
                }

                $builder->register(RouteCollection::class, RouteCollection::class)->setSynthetic(true)->setPublic(true);
                $builder->register(EntryController::class, EntryController::class)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
                $builder->register(LoggerInterface::class, RecordingLogger::class)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
                if (!$hostSession) {
                    $builder->register(HttpKernelFactory::SESSION_ID, Session::class)
                        ->setArguments([new Definition(MockArraySessionStorage::class)])
                        ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
                }

                if ($extra instanceof Closure) {
                    $extra($builder);
                }
            });

            $builder->set(RouterInterface::class, $router);
            $builder->set(RouteCollection::class, $collection);

            return $builder;
        };
    }

    /**
     * The access wiring a product with login has: an authenticator, and the
     * session composition's CSRF services, which add the token share listener
     * the gate's CSRF step needs.
     */
    public static function withAccess(ContainerBuilder $builder): void
    {
        $builder->register(AuthenticatorInterface::class, RecordingAuthenticator::class)
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->setAlias(SessionInterface::class, HttpKernelFactory::SESSION_ID);
        CsrfServices::register($builder);
    }
}
