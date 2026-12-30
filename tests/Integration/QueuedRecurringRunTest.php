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

use core\task\manager;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * A recurring command that goes to the queue, on Moodle's real cron scripts,
 * each in a process of its own: the next run does not start while the one before
 * waits, runs, or was lost and Moodle will run it again.
 *
 * @internal
 */
final class QueuedRecurringRunTest extends MoodleSiteTestCase
{
    private const string COMPONENT = 'local_fixtureone';

    private const string QUEUE = '\local_fixtureone\task\queue_task';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clear();
    }

    protected function tearDown(): void
    {
        $this->clear();
        parent::tearDown();
    }

    #[Test]
    public function twoCronsAtOnceSendOneRun(): void
    {
        $first = self::start('scheduled_task.php', '--execute=\local_fixtureone\task\recurring_task');
        $second = self::start('scheduled_task.php', '--execute=\local_fixtureone\task\recurring_task');
        self::finish($first);
        self::finish($second);
        self::schedule();

        self::assertCount(1, self::rows());
        self::assertSame(0, self::runs());

        global $CFG;
        $output = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($CFG->dirroot . '/local/fixtureone/cli/run_recurring.php') . ' FixtureRecurringCommand 2>&1', $output, $status);
        self::assertSame(3, $status, 'by hand it waits too: ' . implode(PHP_EOL, $output));

        self::runCron();
        self::assertSame(1, self::runs());
        self::assertNull(self::turn());

        self::schedule();
        self::assertCount(1, self::rows(), 'the run before ended');
    }

    #[Test]
    public function theNextRunWaitsForTheOneThatAnotherCronRuns(): void
    {
        set_config('recurring_hold', 1, self::COMPONENT);
        self::schedule();
        $worker = self::start('adhoc_task.php', '--execute');
        self::until(static fn (): bool => self::runs() === 1);

        self::schedule();
        self::assertCount(1, self::rows(), 'only the one that runs');

        unset_config('recurring_hold', self::COMPONENT);
        self::finish($worker);
        self::assertSame([], self::rows());
        self::assertNull(self::turn());
    }

    #[Test]
    public function aRunWhoseCronDiedKeepsTheTurnUntilMoodleRunsItAgain(): void
    {
        global $DB;

        set_config('recurring_hold', 1, self::COMPONENT);
        self::schedule();
        $worker = self::start('adhoc_task.php', '--execute');
        self::until(static fn (): bool => self::runs() === 1);
        proc_terminate($worker[0], 9);
        self::until(static fn (): bool => !proc_get_status($worker[0])['running']);
        unset_config('recurring_hold', self::COMPONENT);

        self::schedule();
        [$row] = self::rows();
        self::assertCount(1, self::rows(), 'the lost one will run again');

        // An hour later, Moodle sees that nobody runs it and gives it back.
        $DB->set_field('task_adhoc', 'timestarted', time() - 2 * HOURSECS, ['id' => $row->id]);
        ob_start();
        manager::cleanup_metadata();
        ob_end_clean();
        self::schedule();
        self::assertSame([$row->id], array_column(self::rows(), 'id'));

        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['id' => $row->id]);
        $cron = self::runCron();

        for ($i = 0; $i < 2 && self::rows() !== []; ++$i) {
            // The lost delivery counts as an attempt, and the retry is a new row.
            $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['classname' => self::QUEUE]);
            $cron .= self::runCron();
        }

        self::assertSame([], self::rows(), $cron);
        self::assertNull(self::turn(), $cron);
        self::schedule();
        self::assertCount(1, self::rows());
    }

    #[Test]
    public function aRunWithNoNewsLosesTheTurnAndItsLateDeliveryDoesNotEndTheNextOne(): void
    {
        global $DB;

        self::schedule();
        [$late] = self::rows();
        $DB->set_field('task_adhoc', 'nextruntime', time() + DAYSECS, ['id' => $late->id]);
        $turn = json_decode((string) self::turn(), true);
        self::assertEqualsWithDelta(time() + DAYSECS, $turn['until'], 60);
        $DB->set_field_select('config_plugins', 'value', json_encode(['until' => time() - 1] + $turn), 'plugin = ? AND ' . $DB->sql_like('name', '?'), [self::COMPONENT, 'middag_turn_%']);

        self::schedule();
        self::assertCount(2, self::rows());
        $next = self::turn();
        self::assertNotSame($turn['number'], json_decode((string) $next, true)['number']);

        // The late one runs alone.
        $DB->set_field('task_adhoc', 'nextruntime', time() + DAYSECS, ['classname' => self::QUEUE]);
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['id' => $late->id]);
        self::runCron();

        self::assertSame(1, self::runs());
        self::assertSame($next, self::turn());
        self::schedule();
        self::assertCount(1, self::rows(), 'the next one still waits');
    }

    /** What cron does when the time of the task comes. */
    private static function schedule(): void
    {
        self::finish(self::start('scheduled_task.php', '--execute=\local_fixtureone\task\recurring_task'));
    }

    /**
     * @return array{resource, array<int, resource>}
     */
    private static function start(string $script, string ...$arguments): array
    {
        $pipes = [];
        $process = proc_open([PHP_BINARY, self::moodleScript($script), ...array_values($arguments)], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        self::assertIsResource($process);

        return [$process, $pipes];
    }

    /**
     * @param array{resource, array<int, resource>} $started
     */
    private static function finish(array $started): string
    {
        $output = (string) stream_get_contents($started[1][1]);
        proc_close($started[0]);

        return $output;
    }

    /**
     * @param callable(): bool $condition
     */
    private static function until(callable $condition): void
    {
        for ($i = 0; $i < 300; ++$i) {
            if ($condition()) {
                return;
            }

            usleep(100_000);
        }

        self::fail('It did not happen in 30 seconds.');
    }

    /**
     * @return list<stdClass>
     */
    private static function rows(): array
    {
        global $DB;

        return array_values($DB->get_records('task_adhoc', ['classname' => self::QUEUE], 'id'));
    }

    private static function runs(): int
    {
        global $DB;

        return (int) $DB->get_field('config_plugins', 'value', ['plugin' => self::COMPONENT, 'name' => 'recurring_runs']);
    }

    private static function turn(): ?string
    {
        global $DB;

        $value = $DB->get_field_select('config_plugins', 'value', 'plugin = ? AND ' . $DB->sql_like('name', '?'), [self::COMPONENT, 'middag_turn_%']);

        return $value === false ? null : (string) $value;
    }

    private function clear(): void
    {
        global $DB;

        unset_config('recurring_hold', self::COMPONENT);
        unset_config('recurring_runs', self::COMPONENT);
        $DB->delete_records_select('config_plugins', 'plugin = ? AND ' . $DB->sql_like('name', '?'), [self::COMPONENT, 'middag_turn_%']);
    }
}
