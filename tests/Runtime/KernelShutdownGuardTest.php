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
use Middag\Moodle\Tests\Runtime\Fixture\ProductBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\ProductBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;

/**
 * Only the serving product's entry registers the framework's fatal-error
 * handler and shutdown cleanup, once per process; a product that is not the
 * serving one, a callback and a task register neither.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class KernelShutdownGuardTest extends EntryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProductBComposition::install();
    }

    #[Test]
    public function twoProductsRegisterOneShutdownGuard(): void
    {
        $this->runAsProductA('/hello');
        $this->script->plugin('productb');

        ProductAKernel::handleReturning('/local/producta/index.php');
        ProductBKernel::handleReturning('/local/producta/index.php');
        ProductAKernel::handleRequest(Request::create('/hello'));
        ProductBKernel::handleRequest(Request::create('/hello'));

        self::assertSame(['fatal-error-handler', 'shutdown-cleanup'], $GLOBALS['__middag_test_shutdown']);
        self::assertTrue((new ReflectionProperty(Kernel::class, 'shutdownGuardRegistered'))->getValue());
    }

    #[Test]
    public function aGuestProductRegistersNoFatalErrorHandler(): void
    {
        $this->runAsProductA('/hello');
        $this->script->plugin('productb');

        ProductBKernel::handleReturning('/local/producta/index.php');
        ProductBKernel::handleRequest(Request::create('/hello'));
        ProductAKernel::handleRequest(Request::create('/hello'));

        self::assertSame([], $GLOBALS['__middag_test_shutdown']);
        self::assertFalse((new ReflectionProperty(Kernel::class, 'shutdownGuardRegistered'))->getValue());
    }
}
