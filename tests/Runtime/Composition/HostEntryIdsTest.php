<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Composition;

use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\Contract\HostLoginPolicyInterface;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Framework\Kernel\Version\LibraryVersionGuard;
use Middag\Framework\Runtime\Internal\StandaloneConsole;
use Middag\Moodle\Privacy\PrivacyProvider;
use Middag\Moodle\Runtime\Kernel;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;

/**
 * Every id the library's callbacks, tasks, privacy delegate and kernel read
 * by id is public in a plugin's container: the bootstrap, its tagging pass
 * or the framework tag it `middag.host_entry`.
 *
 * @internal
 */
#[CoversClass(Kernel::class)]
#[RunTestsInSeparateProcesses]
final class HostEntryIdsTest extends KernelTestCase
{
    /** The ids `src/` reads through a plugin's `Kernel::get()`. */
    private const array IDS = [
        HttpKernelFactory::ACCESS_READER_ID,
        HttpKernelFactory::ACCESS_GATE_ID,
        HostLoginPolicyInterface::class,
        HttpKernelFactory::REQUEST_STACK_ID,
        HttpKernelFactory::KERNEL_ID,
        ResponseEmitterInterface::class,
        LibraryVersionGuard::class,
        PrivacyProvider::PROVIDERS_ID,
        CommandSerializer::class,
        RecurringCommandCatalog::class,
        StandaloneConsole::class,
        WorkerServices::FACTORY_ID,
        'messenger.bus.default',
        // The ids Kernel reads from the compiled container itself.
        ConnectionAdapterInterface::class,
        EventDispatcherRegistrar::SERVICE_ID,
        FacadeSwapPass::REGISTRY_ID,
        LoggerInterface::class,
    ];

    #[Test]
    public function everyIdTheLibraryReadsIsAHostEntry(): void
    {
        QueueComposition::install();

        foreach (self::IDS as $id) {
            self::assertTrue(PluginAKernel::container()->has($id), sprintf('"%s" is not public.', $id));
            self::assertIsObject(PluginAKernel::get($id));
        }
    }
}
