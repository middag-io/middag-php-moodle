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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The adapter ships no export of its own and carries no extension-export or
 * availability probe.
 *
 * @internal
 */
#[CoversClass(DiBridgeSupport::class)]
final class DiBridgeSupportShapeTest extends TestCase
{
    protected function setUp(): void
    {
        $this->reset();
    }

    protected function tearDown(): void
    {
        $this->reset();
    }

    #[Test]
    public function noExportByDefault(): void
    {
        $hook = new class {
            /** @var array<string, callable> */
            public array $defs = [];

            public function add_definition(string $id, callable $factory): void
            {
                $this->defs[$id] = $factory;
            }
        };

        DiBridgeSupport::configure($hook);

        self::assertSame([], $hook->defs);
        self::assertSame([], DiBridgeSupport::getExportedServiceIds());
    }

    #[Test]
    public function noExtensionExportsMethod(): void
    {
        self::assertFalse((new ReflectionClass(DiBridgeSupport::class))->hasMethod('getExtensionExports'));
    }

    #[Test]
    public function noIsAvailableMethod(): void
    {
        self::assertFalse((new ReflectionClass(DiBridgeSupport::class))->hasMethod('isAvailable'));
    }

    private function reset(): void
    {
        (new ReflectionProperty(DiBridgeSupport::class, 'exports'))->setValue(null, []);
        (new ReflectionProperty(DiBridgeSupport::class, 'exportedIds'))->setValue(null, []);
        (new ReflectionProperty(DiBridgeSupport::class, 'configured'))->setValue(null, false);
    }
}
