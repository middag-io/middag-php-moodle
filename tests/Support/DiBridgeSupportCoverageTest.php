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

use Closure;
use Middag\Moodle\Support\DiBridgeSupport;
use Middag\Moodle\Support\VersionSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use stdClass;

/**
 * @internal
 */
#[CoversClass(DiBridgeSupport::class)]
final class DiBridgeSupportCoverageTest extends TestCase
{
    private mixed $prevCfg;

    protected function setUp(): void
    {
        $this->prevCfg = $GLOBALS['CFG'] ?? null;
        $this->resetExports();
    }

    protected function tearDown(): void
    {
        $this->resetExports();
        $GLOBALS['CFG'] = $this->prevCfg;

        // Force VersionSupport to re-read $CFG on its next use.
        (new ReflectionProperty(VersionSupport::class, 'bootstrapped'))->setValue(null, false);
    }

    #[Test]
    public function testGetExportedServiceIdsIsEmptyUntilConfigured(): void
    {
        // registerExport() only records locally; core\di::get() cannot resolve
        // the id until configure() pushes it into Moodle's DI builder, so the
        // getter must not report it as exposed yet.
        DiBridgeSupport::registerExport('local_example', 'svc.x', static fn (): stdClass => new stdClass());

        self::assertSame([], DiBridgeSupport::getExportedServiceIds());
    }

    #[Test]
    public function testGetExportedServiceIdsListsIdsAfterConfigure(): void
    {
        DiBridgeSupport::registerExport('local_example', 'svc.x', static fn (): stdClass => new stdClass());
        DiBridgeSupport::registerExport('local_example', 'svc.y', static fn (): stdClass => new stdClass());

        $hook = new class {
            public function add_definition(string $id, Closure $factory): void {}
        };
        DiBridgeSupport::configure($hook, 'local_example');

        self::assertSame(['svc.x', 'svc.y'], DiBridgeSupport::getExportedServiceIds());
    }

    #[Test]
    public function testConfigureRegistersExportsIntoTheHook(): void
    {
        $factory = static fn (): stdClass => new stdClass();
        DiBridgeSupport::registerExport('local_example', 'svc.a', $factory);

        $hook = new class {
            /** @var array<string, callable> */
            public array $defs = [];

            public function add_definition(string $id, Closure $factory): void
            {
                $this->defs[$id] = $factory;
            }
        };

        DiBridgeSupport::configure($hook, 'local_example');

        self::assertArrayHasKey('svc.a', $hook->defs);
    }

    #[Test]
    public function testConfigureSwallowsHookErrors(): void
    {
        DiBridgeSupport::registerExport('local_example', 'svc.b', static fn (): stdClass => new stdClass());

        $hook = new class {
            public bool $called = false;

            public function add_definition(string $id, Closure $factory): never
            {
                $this->called = true;

                throw new RuntimeException('hook rejected definition');
            }
        };

        // Must not propagate: the loop body ran (called === true) and the
        // Throwable was caught + traced rather than surfaced to the caller.
        DiBridgeSupport::configure($hook, 'local_example');

        self::assertTrue($hook->called);
    }

    #[Test]
    public function testConfigureIsolatesAFailingExportPerId(): void
    {
        // One export the DI builder rejects must not abort the registration
        // of every export after it in iteration order — and the rejected id
        // must not be reported as exposed.
        DiBridgeSupport::registerExport('local_example', 'svc.bad', static fn (): stdClass => new stdClass());
        DiBridgeSupport::registerExport('local_example', 'svc.good', static fn (): stdClass => new stdClass());

        $hook = new class {
            /** @var array<string, callable> */
            public array $defs = [];

            public function add_definition(string $id, Closure $factory): void
            {
                if ($id === 'svc.bad') {
                    throw new RuntimeException('hook rejected definition');
                }
                $this->defs[$id] = $factory;
            }
        };

        DiBridgeSupport::configure($hook, 'local_example');

        self::assertArrayHasKey('svc.good', $hook->defs);
        self::assertSame(['svc.good'], DiBridgeSupport::getExportedServiceIds());
    }

    private function resetExports(): void
    {
        DiBridgeSupport::reset();
    }
}
