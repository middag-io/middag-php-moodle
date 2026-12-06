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
 * The request has the host and port of `$CFG->wwwroot`, not those of the
 * `Host` header: behind `$CFG->reverseproxy` the header can carry the
 * internal name, and a forged one changes no generated URL.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelRequestHostTest extends EntryTestCase
{
    #[Test]
    public function theRequestOriginIsWwwrootBehindAReverseProxy(): void
    {
        global $CFG;
        $CFG->wwwroot = 'https://moodle.example:8443';
        $CFG->reverseproxy = true;
        $this->globalsFor('/local/producta/index.php', '/echo');
        $_SERVER['HTTP_HOST'] = 'internal-node:8080';
        $_SERVER['SERVER_NAME'] = 'internal-node';
        $_SERVER['SERVER_PORT'] = '8080';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'edge.example';

        $request = ProductAKernel::request();

        self::assertSame('https://moodle.example:8443', $request->getSchemeAndHttpHost());
        self::assertSame('moodle.example', $request->getHost());
        self::assertSame(8443, $request->getPort());
        self::assertSame('moodle.example:8443', $request->headers->get('Host'));
    }

    #[Test]
    public function aForgedHostHeaderDoesNotChangeGeneratedUrls(): void
    {
        EntryComposition::install(ProductAKernel::class, 'local_producta', static function (ContainerBuilder $builder): void {
            $builder->setAlias('test.request_context', RequestContext::class)->setPublic(true);
        });
        $this->runAsProductA('/echo');
        $_SERVER['HTTP_HOST'] = 'evil.example';

        $response = ProductAKernel::handleReturning('/local/producta/index.php');
        $echo = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('https://moodle.example', $echo['origin']);
        self::assertSame('moodle.example', $echo['host']);

        $context = ProductAKernel::get('test.request_context');
        self::assertSame('moodle.example', $context->getHost());
        self::assertSame('https', $context->getScheme());
    }
}
