<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime;

use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Runtime\Fixture\EntryComposition;
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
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
        $_SERVER['REQUEST_URI'] = '/local/producta/index.php/echo';

        $request = ProductAKernel::request('/local/producta/index.php');

        self::assertSame('/local/producta/index.php', $request->getBaseUrl());
        self::assertSame('/echo', $request->getPathInfo());
        self::assertSame('/local/producta/index.php', $request->server->get('SCRIPT_NAME'));
        self::assertSame('/local/producta/index.php', $request->server->get('PHP_SELF'));
        self::assertSame('index.php', $request->server->get('SCRIPT_FILENAME'));
    }

    #[Test]
    public function baseUrlSurvivesTheRouterListener(): void
    {
        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->setAlias('test.request_context', RequestContext::class)->setPublic(true);
        });
        $this->runAsProductA('/echo');

        $response = ProductAKernel::handleReturning('/local/producta/index.php');
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('/echo', $echo['path'], 'The router matched the path under the base URL.');
        self::assertSame('/local/producta/index.php', ProductAKernel::get('test.request_context')->getBaseUrl());
    }

    #[Test]
    public function nullBaseUrlKeepsTheRequestBase(): void
    {
        $this->globalsFor('/local/producta/index.php', '/echo');
        $_SERVER['SCRIPT_FILENAME'] = '/var/www/moodle/local/producta/index.php';

        $request = ProductAKernel::request();

        self::assertSame('/local/producta/index.php', $request->getBaseUrl());
        self::assertSame('/echo', $request->getPathInfo());
    }
}
