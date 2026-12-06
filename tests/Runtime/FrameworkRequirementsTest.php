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

use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes\DiscoveredService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The framework contracts the Moodle composition relies on: discovery over a
 * plugin's `classes/` directory and the host hint in the environment.
 *
 * @internal
 */
#[CoversNothing]
#[RunTestsInSeparateProcesses]
final class FrameworkRequirementsTest extends TestCase
{
    #[Test]
    public function discoveryReadsTheClassesDirectory(): void
    {
        $root = __DIR__ . '/Fixture/Discovery';
        self::assertDirectoryDoesNotExist($root . '/src', 'A plugin directory has no src/.');

        $builder = new ContainerBuilder();
        ServiceDiscovery::register($builder, $root, 'Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes', sourceDirectory: 'classes');

        self::assertTrue($builder->hasDefinition(DiscoveredService::class));
    }

    #[Test]
    public function theHintReachesGetEnvironment(): void
    {
        self::assertFalse(\defined('PHPUNIT_TEST'));
        putenv('MIDDAG_ENV');
        putenv('APP_ENV');

        Environment::reportHostHint('dev');
        self::assertSame(Environment::ENV_DEV, Environment::getEnvironment());

        Environment::reportHostHint(null);
        self::assertSame(Environment::ENV_PROD, Environment::getEnvironment());

        Environment::reset();
    }
}
