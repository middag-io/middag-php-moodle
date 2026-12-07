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
 * A message the plugin queues on its adhoc transport runs under Moodle's
 * real cron, in another process, as the Moodle user of its stamp. The task
 * itself carries no user: the user travels in the envelope (MDL-027, item 5).
 *
 * @internal
 */
#[CoversNothing]
final class AdhocTaskRunsAsUserTest extends MoodleSiteTestCase
{
    #[Test]
    public function theMessageRunsAsTheUserOfItsStamp(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $marker = 'asuser' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]);

        $task = $DB->get_record_select('task_adhoc', 'classname = ? AND ' . $DB->sql_like('customdata', '?'), ['\local_fixtureone\task\queue_task', '%' . $marker . '%']);
        self::assertNotFalse($task, 'the message was not queued as an adhoc task');
        self::assertNull($task->userid, 'the task carries no user');
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));

        $cron = self::runCron();

        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        self::assertFalse($DB->record_exists('task_adhoc', ['id' => $task->id]));
        unset_config('run_' . $marker, 'local_fixtureone');
    }
}
