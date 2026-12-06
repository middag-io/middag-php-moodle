<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Routing;

use Middag\Moodle\Http\Routing\PluginAwareUrlGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * A route of an external plugin is generated under that plugin's entry
 * point; any other route is generated under the base URL of the context. The
 * context is never left changed.
 *
 * @internal
 */
#[CoversClass(PluginAwareUrlGenerator::class)]
final class PluginAwareUrlGeneratorTest extends TestCase
{
    #[Test]
    public function aRouteWithoutPluginBaseUsesTheBaseUrlOfTheContext(): void
    {
        $generator = $this->generator('/mod/unit/view.php');

        self::assertSame('/mod/unit/view.php/plain', $generator->generate('plain'));
    }

    #[Test]
    public function aRouteWithPluginBaseUsesItInPlaceOfTheContextBase(): void
    {
        $generator = $this->generator('/local/example/index.php');

        self::assertSame('/local/yourplugin/index.php/dashboard', $generator->generate('plugin'));
    }

    #[Test]
    public function theSitePathGoesInFrontOfThePluginBase(): void
    {
        $generator = $this->generator('/moodle/local/example/index.php', '/moodle');

        self::assertSame('/moodle/local/yourplugin/index.php/dashboard', $generator->generate('plugin'));
    }

    #[Test]
    public function theContextBaseIsRestoredAfterTheGeneration(): void
    {
        $context = new RequestContext('/local/example/index.php');
        $generator = new PluginAwareUrlGenerator($this->routes(), $context);

        $generator->generate('plugin');

        self::assertSame('/local/example/index.php', $context->getBaseUrl());
    }

    #[Test]
    public function theContextBaseIsRestoredWhenTheGenerationFails(): void
    {
        $context = new RequestContext('/local/example/index.php');
        $routes = $this->routes();
        $routes->add('needs_id', (new Route('/items/{id}'))->setDefault('_plugin_base', '/local/yourplugin/index.php'));

        $generator = new PluginAwareUrlGenerator($routes, $context);

        try {
            $generator->generate('needs_id');
            self::fail('A missing parameter must throw.');
        } catch (Throwable) {
            self::assertSame('/local/example/index.php', $context->getBaseUrl());
        }
    }

    #[Test]
    public function anAbsoluteUrlKeepsTheHostOfTheContext(): void
    {
        $context = new RequestContext('/local/example/index.php', 'GET', 'moodle.example', 'https');
        $generator = new PluginAwareUrlGenerator($this->routes(), $context);

        self::assertSame('https://moodle.example/local/yourplugin/index.php/dashboard', $generator->generate('plugin', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    #[Test]
    public function anUnknownRouteThrows(): void
    {
        $this->expectException(RouteNotFoundException::class);

        $this->generator('/local/example/index.php')->generate('missing');
    }

    private function generator(string $base, string $sitePath = ''): PluginAwareUrlGenerator
    {
        return new PluginAwareUrlGenerator($this->routes(), new RequestContext($base), $sitePath);
    }

    private function routes(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add('plain', new Route('/plain'));
        $routes->add('plugin', (new Route('/dashboard'))->setDefault('_plugin_base', '/local/yourplugin/index.php'));

        return $routes;
    }
}
