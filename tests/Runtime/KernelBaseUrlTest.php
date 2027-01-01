<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Support\RouterBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RequestContext;

/**
 * A non-null `$baseUrl` is applied to the request the entry builds, through
 * its server parameters, and survives the router listener, which copies the
 * request's base URL into the routing context on every request. A null
 * `$baseUrl` leaves the base URL to the request.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelBaseUrlTest extends EntryTestCase
{
    #[Test]
    public function baseUrlIsAppliedToTheRequest(): void
    {
        // The globals name another entry script: the argument wins.
        $this->globalsFor('/r.php', '/echo');
        $_SERVER['REQUEST_URI'] = '/local/plugina/index.php/echo';

        $request = PluginAKernel::request('/local/plugina/index.php');

        self::assertSame('/local/plugina/index.php', $request->getBaseUrl());
        self::assertSame('/echo', $request->getPathInfo());
        self::assertSame('/local/plugina/index.php', $request->server->get('SCRIPT_NAME'));
        self::assertSame('/local/plugina/index.php', $request->server->get('PHP_SELF'));
        self::assertSame('index.php', $request->server->get('SCRIPT_FILENAME'));
    }

    #[Test]
    public function baseUrlSurvivesTheRouterListener(): void
    {
        EntryComposition::install(PluginAKernel::class, 'local_plugina', static function (ContainerBuilder $builder): void {
            $builder->setAlias('test.request_context', RequestContext::class)->setPublic(true);
        });
        $this->runAsPluginA('/echo');

        $response = PluginAKernel::handleReturning('/local/plugina/index.php');
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('/echo', $echo['path'], 'The router matched the path under the base URL.');
        self::assertSame('/local/plugina/index.php', PluginAKernel::get('test.request_context')->getBaseUrl());
    }

    #[Test]
    public function thePluginEntryNeverCarriesTheNativeRouterMark(): void
    {
        // Only the native router bridge sets the mark; a client cannot ask for it.
        $this->globalsFor('/local/plugina/index.php', '/echo');
        $_GET[RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE] = '1';
        $_POST[RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE] = '1';
        $_COOKIE[RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE] = '1';
        $_SERVER['HTTP_' . strtoupper(RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE)] = '1';

        $request = PluginAKernel::request();

        self::assertFalse($request->attributes->has(RouterBridgeSupport::NATIVE_ROUTER_ATTRIBUTE));
    }

    #[Test]
    public function nullBaseUrlKeepsTheRequestBase(): void
    {
        $this->globalsFor('/local/plugina/index.php', '/echo');
        $_SERVER['SCRIPT_FILENAME'] = '/var/www/moodle/local/plugina/index.php';

        $request = PluginAKernel::request();

        self::assertSame('/local/plugina/index.php', $request->getBaseUrl());
        self::assertSame('/echo', $request->getPathInfo());
    }

    #[Test]
    public function aListEmptiedInAMoodleFormIsAnEmptyList(): void
    {
        $this->globalsFor('/local/plugina/index.php', '/echo');
        $_POST = ['tags' => '_qf__force_multiselect_submission', 'title' => 'T', 'kept' => ['x']];

        try {
            self::assertSame(['tags' => [], 'title' => 'T', 'kept' => ['x']], PluginAKernel::request()->request->all());
        } finally {
            $_POST = [];
        }
    }
}
