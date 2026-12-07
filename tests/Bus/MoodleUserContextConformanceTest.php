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

use core\task\adhoc_task;
use core\task\manager as task_manager;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Tests\Bus\Fixture\MoodleUserContextConformanceCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The user context kit, with an adhoc task queued without a user as the system work: cron runs it as the cron user, and the resolver names no user.
 *
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
final class MoodleUserContextConformanceTest extends MoodleUserContextConformanceCase
{
    protected function actAsSystemWork(): void
    {
        $task = new class extends adhoc_task {};
        task_manager::$runningtask = $task;
    }
}
