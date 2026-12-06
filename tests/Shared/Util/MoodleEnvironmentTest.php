<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Shared\Util;

use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Runtime\MoodleEnvironmentHint;
use Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes\DevOnlyService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Moodle's signals reach the framework's environment as raw hints, which the
 * framework maps. Each test runs in its own process without `PHPUNIT_TEST`,
 * the constant the framework reads before any hint.
 *
 * @internal
 */
#[CoversClass(MoodleEnvironmentHint::class)]
#[RunTestsInSeparateProcesses]
final class MoodleEnvironmentTest extends TestCase
{
    protected function setUp(): void
    {
        self::assertFalse(\defined('PHPUNIT_TEST'), 'The process must not carry the PHPUnit flag of Moodle.');

        putenv('MIDDAG_ENV');
        putenv('APP_ENV');
        Environment::reset();

        global $CFG;
        $CFG = new stdClass();
    }

    protected function tearDown(): void
    {
        putenv('MIDDAG_ENV');
        Environment::reset();
    }

    #[Test]
    public function behatIsTest(): void
    {
        \define('BEHAT_SITE_RUNNING', true);

        MoodleEnvironmentHint::report();

        self::assertSame(MoodleEnvironmentHint::TEST, MoodleEnvironmentHint::hint());
        self::assertSame(Environment::ENV_TEST, Environment::getEnvironment());
    }

    #[Test]
    public function debugdeveloperIsDev(): void
    {
        global $CFG;
        $CFG->debugdeveloper = true;

        MoodleEnvironmentHint::report();

        self::assertSame(Environment::ENV_DEV, Environment::getEnvironment());
    }

    #[Test]
    public function noHintIsProd(): void
    {
        global $CFG;
        // A plugin configuration key is never read.
        $CFG->local_example_environment = 'dev';

        MoodleEnvironmentHint::report();

        self::assertNull(MoodleEnvironmentHint::hint());
        self::assertSame(Environment::ENV_PROD, Environment::getEnvironment());
    }

    #[Test]
    public function theEnvironmentVariableWins(): void
    {
        global $CFG;
        $CFG->debugdeveloper = true;
        putenv('MIDDAG_ENV=prod');

        MoodleEnvironmentHint::report();

        self::assertSame(Environment::ENV_PROD, Environment::getEnvironment());
    }

    #[Test]
    public function whenSeesTheMoodleHint(): void
    {
        global $CFG;
        $CFG->debugdeveloper = true;
        MoodleEnvironmentHint::report();

        $dev = new ContainerBuilder();
        ServiceDiscovery::register($dev, \dirname(__DIR__, 2) . '/Runtime/Fixture/Discovery', 'Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes', sourceDirectory: 'classes');

        $CFG->debugdeveloper = false;
        MoodleEnvironmentHint::report();

        $prod = new ContainerBuilder();
        ServiceDiscovery::register($prod, \dirname(__DIR__, 2) . '/Runtime/Fixture/Discovery', 'Middag\Moodle\Tests\Runtime\Fixture\Discovery\classes', sourceDirectory: 'classes');

        self::assertTrue(self::registers($dev, DevOnlyService::class));
        self::assertFalse(self::registers($prod, DevOnlyService::class));
    }

    /** Whether discovery registered the class as a service; an excluded class keeps only a marker definition. */
    private static function registers(ContainerBuilder $builder, string $class): bool
    {
        return $builder->hasDefinition($class) && !$builder->getDefinition($class)->hasTag('container.excluded');
    }
}
