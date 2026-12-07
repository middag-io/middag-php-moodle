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

use Middag\Moodle\Exception\MoodleConfigurationException;
use Middag\Moodle\Runtime\Container\MoodleCheckingPass;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The compile fails for an expression or an interval Moodle cannot express,
 * before any install, an exact interval compiles, and the checking pass sees
 * `transports`, which the catalog does not carry.
 *
 * @internal
 */
#[CoversClass(MoodleCheckingPass::class)]
final class RecurringCommandCompileCheckTest extends TestCase
{
    #[Test]
    public function anInexpressibleExpressionFailsTheCompile(): void
    {
        $command = RecurringFixture::command("cron: '@hourly'");

        try {
            FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($command): void {
                $builder->register($command, $command)->setAutoconfigured(true);
            });
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString($command, $moodleConfigurationException->getMessage());
            self::assertStringContainsString('@hourly', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    public function transportsFailTheCompile(): void
    {
        $command = RecurringFixture::command("cron: '0 3 * * *', transports: 'async'");

        try {
            FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($command): void {
                $builder->register($command, $command)->setAutoconfigured(true);
            });
            self::fail('The compile must fail: the catalog does not carry transports, the attribute does.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('transports', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    public function anExpressibleCommandCompiles(): void
    {
        $command = RecurringFixture::command("cron: '*/10 2-4 * * 1,3'");

        $builder = FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($command): void {
            $builder->register($command, $command)->setAutoconfigured(true);
        });

        self::assertTrue($builder->isCompiled());
    }

    #[Test]
    public function anExactIntervalCompiles(): void
    {
        $command = RecurringFixture::command("every: '1 day'");

        $builder = FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($command): void {
            $builder->register($command, $command)->setAutoconfigured(true);
        });

        self::assertTrue($builder->isCompiled());
    }

    #[Test]
    public function anInexactIntervalFailsTheCompileWithTheReason(): void
    {
        $command = RecurringFixture::command('every: 5400');

        try {
            FixtureComposition::compile('local_plugina', static function (ContainerBuilder $builder) use ($command): void {
                $builder->register($command, $command)->setAutoconfigured(true);
            });
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString($command, $moodleConfigurationException->getMessage());
            self::assertStringContainsString('every "5400"', $moodleConfigurationException->getMessage());
            self::assertStringContainsString('uneven gaps', $moodleConfigurationException->getMessage());
        }
    }

    #[Test]
    public function theCheckingPassRunsAfterTheFrameworkPassAndBeforeTheSchedulePass(): void
    {
        self::assertSame(5, MoodleCheckingPass::PRIORITY);
    }
}
