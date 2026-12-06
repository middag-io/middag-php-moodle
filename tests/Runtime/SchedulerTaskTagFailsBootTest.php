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
use Middag\Moodle\Tests\Runtime\Fixture\FixtureComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A `scheduler.task` tag fails the Moodle compile, through the checking pass:
 * no process consumes a Symfony scheduler there.
 *
 * @internal
 */
#[CoversClass(MoodleCheckingPass::class)]
final class SchedulerTaskTagFailsBootTest extends TestCase
{
    #[Test]
    public function aSchedulerTaskTagFailsTheCompile(): void
    {
        try {
            FixtureComposition::compile('local_producta', static function (ContainerBuilder $builder): void {
                $builder->register('fixture.cron_task', stdClass::class)
                    ->addTag('scheduler.task', ['trigger' => '*/5 * * * *', 'schedule' => 'default']);
            });
            self::fail('The compile must fail.');
        } catch (MoodleConfigurationException $moodleConfigurationException) {
            self::assertStringContainsString('scheduler.task', $moodleConfigurationException->getMessage());
            self::assertStringContainsString('fixture.cron_task', $moodleConfigurationException->getMessage());
            self::assertStringContainsString('#[RecurringCommand]', $moodleConfigurationException->getMessage());
        }
    }
}
