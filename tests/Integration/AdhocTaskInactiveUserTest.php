<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * A message queued for a user who is no longer active when cron runs it does
 * not run and is not lost: the task carries no user, so cron does not delete
 * it, and the Worker's user check sends the message to the failure transport
 * (MDL-027, item 5).
 *
 * @internal
 */
#[CoversNothing]
final class AdhocTaskInactiveUserTest extends MoodleSiteTestCase
{
    #[Test]
    public function aMessageOfAUserSuspendedBeforeCronEndsInTheFailureTransport(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'inactive' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $failedBefore = $DB->count_records('local_fixtureone_failed');

        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);
        $task = $DB->get_record_select('task_adhoc', 'classname = ? AND ' . $DB->sql_like('customdata', '?'), ['\local_fixtureone\task\queue_task', '%' . $marker . '%']);
        self::assertNotFalse($task);

        // Suspended as the user edit page does it, between the send and cron.
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);

        $cron = self::runCron();

        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertFalse($DB->record_exists('task_adhoc', ['id' => $task->id]), 'the row is consumed');
        self::assertSame($failedBefore + 1, $DB->count_records('local_fixtureone_failed'), 'the message is kept in the failure transport: ' . $cron);
        self::assertTrue($DB->record_exists_select('local_fixtureone_failed', $DB->sql_like('body', '?'), ['%' . $marker . '%']));
    }
}
