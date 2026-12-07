<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use core\task\manager as task_manager;
use core\task\scheduled_task;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Tests\Bus\Fixture\MoodleUserContextConformanceCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The user context kit, with a scheduled task that dispatches directly as the system work: cron runs it as the cron user, and the resolver names no user.
 *
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
final class MoodleUserContextScheduledTaskConformanceTest extends MoodleUserContextConformanceCase
{
    protected function actAsSystemWork(): void
    {
        task_manager::$runningtask = new scheduled_task();
    }
}
