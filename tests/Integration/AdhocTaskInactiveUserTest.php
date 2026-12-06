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
 * The deliberate exception: a message queued for a user who is no longer
 * active is dropped by Moodle's cron without running.
 *
 * @internal
 */
#[CoversNothing]
final class AdhocTaskInactiveUserTest extends MoodleSiteTestCase
{
    #[Test]
    public function aMessageOfASuspendedUserIsDroppedWithoutRunning(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'inactive' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);
        $task = $DB->get_record('task_adhoc', ['classname' => '\local_fixtureone\task\queue_task', 'userid' => $user->id]);
        self::assertNotFalse($task);

        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);

        $cron = self::runCron();

        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertFalse($DB->record_exists('task_adhoc', ['id' => $task->id]));
    }
}
