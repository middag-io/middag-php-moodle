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
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBComposition;
use Middag\Moodle\Tests\Runtime\Fixture\PluginBKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Request;

/**
 * Only the serving plugin's entry registers the framework's fatal-error
 * handler and shutdown cleanup, once per process; a plugin that is not the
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

        PluginBComposition::install();
    }

    #[Test]
    public function twoPluginsRegisterOneShutdownGuard(): void
    {
        $this->runAsPluginA('/hello');
        $this->script->plugin('pluginb');

        PluginAKernel::handleReturning('/local/plugina/index.php');
        PluginBKernel::handleReturning('/local/plugina/index.php');
        PluginAKernel::handleRequest(Request::create('/hello'));
        PluginBKernel::handleRequest(Request::create('/hello'));

        self::assertSame(['fatal-error-handler', 'shutdown-cleanup'], $GLOBALS['__middag_test_shutdown']);
        self::assertTrue((new ReflectionProperty(Kernel::class, 'shutdownGuardRegistered'))->getValue());
    }

    #[Test]
    public function aGuestPluginRegistersNoFatalErrorHandler(): void
    {
        $this->runAsPluginA('/hello');
        $this->script->plugin('pluginb');

        PluginBKernel::handleReturning('/local/plugina/index.php');
        PluginBKernel::handleRequest(Request::create('/hello'));
        PluginAKernel::handleRequest(Request::create('/hello'));

        self::assertSame([], $GLOBALS['__middag_test_shutdown']);
        self::assertFalse((new ReflectionProperty(Kernel::class, 'shutdownGuardRegistered'))->getValue());
    }
}
