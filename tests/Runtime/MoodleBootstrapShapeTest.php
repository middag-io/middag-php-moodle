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

use Middag\Framework\Kernel\Contract\BootstrapInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * MoodleBootstrap is final, @api, implements BootstrapInterface, has no
 * static register(), and answers platform() and getProjectRoot() for its
 * own component.
 *
 * @internal
 */
#[CoversClass(MoodleBootstrap::class)]
final class MoodleBootstrapShapeTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_component_dir']);
    }

    #[Test]
    public function implementsBootstrapInterface(): void
    {
        $reflection = new ReflectionClass(MoodleBootstrap::class);

        self::assertTrue($reflection->implementsInterface(BootstrapInterface::class));
        self::assertTrue($reflection->isFinal());
        self::assertStringContainsString('@api', (string) $reflection->getDocComment());
    }

    #[Test]
    public function hasNoStaticRegister(): void
    {
        $reflection = new ReflectionClass(MoodleBootstrap::class);

        self::assertFalse($reflection->hasMethod('register'));

        foreach ($reflection->getMethods() as $method) {
            if ($method->isStatic()) {
                self::assertNotSame('register', $method->getName());
            }
        }
    }

    #[Test]
    public function platformIsMoodle(): void
    {
        self::assertSame('moodle', (new MoodleBootstrap('local_example', 'local_example_failed'))->platform());
    }

    #[Test]
    public function projectRootIsTheComponentDirectory(): void
    {
        $GLOBALS['__middag_test_component_dir'] = '/var/www/moodle/local/example';

        self::assertSame('/var/www/moodle/local/example', (new MoodleBootstrap('local_example', 'local_example_failed'))->getProjectRoot());
    }
}
