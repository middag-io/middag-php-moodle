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
use Middag\Moodle\Tests\Runtime\Fixture\EntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;

/**
 * The request is HTTPS when `is_https()` or `$CFG->sslproxy` says so, so
 * `Request::isSecure()` agrees with the `Secure` flag Moodle puts on its own
 * session cookie. No trusted proxy is set and no `X-Forwarded-*` header is read.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelRequestSchemeTest extends EntryTestCase
{
    #[Test]
    public function theRequestIsHttpsWhenIsHttpsSaysSo(): void
    {
        global $CFG;
        $CFG->wwwroot = 'http://moodle.example';
        $GLOBALS['__middag_test_is_https'] = true;
        $this->globalsFor('/local/producta/index.php', '/echo');

        $request = ProductAKernel::request();

        self::assertTrue($request->isSecure());
        self::assertSame('https', $request->getScheme());
        self::assertSame(443, $request->getPort());
    }

    #[Test]
    public function theRequestIsHttpsBehindAnSslProxy(): void
    {
        global $CFG;
        $CFG->wwwroot = 'http://moodle.example';
        $CFG->sslproxy = true;
        $GLOBALS['__middag_test_is_https'] = false;
        $this->globalsFor('/local/producta/index.php', '/echo');

        self::assertTrue(ProductAKernel::request()->isSecure());
    }

    #[Test]
    public function theRequestIsHttpWhenNeitherSaysSo(): void
    {
        global $CFG;
        $CFG->wwwroot = 'http://moodle.example';
        $GLOBALS['__middag_test_is_https'] = false;
        $this->globalsFor('/local/producta/index.php', '/echo');
        $_SERVER['HTTPS'] = 'on';

        $request = ProductAKernel::request();

        self::assertFalse($request->isSecure(), 'The scheme comes from Moodle, not from the server variables.');
        self::assertSame('http', $request->getScheme());
        self::assertSame(80, $request->getPort());
    }

    #[Test]
    public function noTrustedProxyIsSetAndNoForwardedHeaderIsRead(): void
    {
        global $CFG;
        $CFG->wwwroot = 'http://moodle.example';
        $GLOBALS['__middag_test_is_https'] = false;
        $this->globalsFor('/local/producta/index.php', '/echo');
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'attacker.example';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7';

        $request = ProductAKernel::request();

        self::assertSame([], Request::getTrustedProxies());
        self::assertFalse($request->isSecure());
        self::assertSame('moodle.example', $request->getHost());
        self::assertSame('10.0.0.1', $request->getClientIp());
    }
}
