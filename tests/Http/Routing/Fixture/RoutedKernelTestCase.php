<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing\Fixture;

use Closure;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouteCollection;

/**
 * A product whose routes are the ones its router read from the controllers'
 * attributes and the ones registered by hand, served through the kernel's
 * plugin entry. The router's collection is the one the kernel matches.
 *
 * @internal
 */
abstract class RoutedKernelTestCase extends EntryTestCase
{
    protected const string ENTRY = '/local/producta/index.php';

    /**
     * @param list<class-string>                   $controllers controllers registered as services and scanned for `#[Route]`
     * @param null|Closure(RouterInterface): void  $manual      routes registered by hand
     * @param null|Closure(ContainerBuilder): void $extra       bindings before the kernel passes
     */
    protected function install(array $controllers, ?Closure $manual = null, ?Closure $extra = null): void
    {
        EntryComposition::install(
            ProductAKernel::class,
            'local_producta',
            static function (ContainerBuilder $builder) use ($controllers, $extra): void {
                foreach ($controllers as $controller) {
                    $builder->register($controller, $controller)->setAutowired(true)->setAutoconfigured(true)->addTag('controller.service_arguments');
                }

                if ($extra instanceof Closure) {
                    $extra($builder);
                }
            },
            entryRoutes: false,
        );

        $inner = FixtureComposition::$builders[ProductAKernel::class];

        FixtureComposition::$builders[ProductAKernel::class] = static function (RouterInterface $router) use ($inner, $controllers, $manual): ContainerBuilder {
            $builder = $inner($router);

            foreach ($controllers as $controller) {
                $router->scanAnnotations($builder, $controller);
            }

            if ($manual instanceof Closure) {
                $manual($router);
            }

            $builder->set(RouteCollection::class, $router->getRoutes());

            return $builder;
        };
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
        $this->script->run($this->script->plugin('producta') . '/index.php');
        $this->globalsFor(self::ENTRY, $path, $method);

        foreach ($headers as $name => $value) {
            $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }

        $_POST = $post;

        if ($post !== []) {
            $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        }

        $_GET = $query;
        $_SERVER['QUERY_STRING'] = http_build_query($query);

        if ($query !== []) {
            $_SERVER['REQUEST_URI'] .= '?' . $_SERVER['QUERY_STRING'];
        }

        return ProductAKernel::handleReturning(self::ENTRY);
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
