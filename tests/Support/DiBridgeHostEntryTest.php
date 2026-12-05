<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Support;

use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureGreeter;
use Middag\Moodle\Tests\Runtime\Fixture\KernelTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\ProductAKernel;
use Middag\Moodle\Tests\Support\Fixture\MoodleDiHook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * An id exported to Moodle's DI carries `middag.host_entry` and resolves
 * through its product's kernel; an untagged export fails at the first
 * resolution with the tag in the message.
 *
 * @internal
 */
#[CoversClass(DiBridgeSupport::class)]
#[RunTestsInSeparateProcesses]
final class DiBridgeHostEntryTest extends KernelTestCase
{
    #[Test]
    public function aTaggedExportResolves(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', FixtureGreeter::class, static fn (): object => ProductAKernel::get(FixtureGreeter::class));
        DiBridgeSupport::configure($hook, 'local_producta');

        self::assertSame('local_producta', $hook->get(FixtureGreeter::class)->greet());
    }

    #[Test]
    public function anUntaggedExportNamesTheTag(): void
    {
        $hook = new MoodleDiHook();
        DiBridgeSupport::registerExport('local_producta', 'fixture.private', static fn (): object => ProductAKernel::get('fixture.private'));
        DiBridgeSupport::configure($hook, 'local_producta');

        // Registering succeeded; the failure comes at the first resolution.
        self::assertSame(['fixture.private'], DiBridgeSupport::getExportedServiceIds());

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessage('middag.host_entry');

        $hook->get('fixture.private');
    }
}
