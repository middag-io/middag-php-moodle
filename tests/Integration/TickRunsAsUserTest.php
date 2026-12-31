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
use local_fixturetwo\app\Kernel as FixtureTwo;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Moodle\Bus\FailedMessagesCli;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\MoodleUserContextMiddleware;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\FailedMessageProcessingMiddleware;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;

/**
 * A plugin tick (a Worker over the transport's own get(), outside cron) runs
 * each message as its Moodle user through the user-context middleware,
 * restores the previous user, and sends a message of an inactive user to the
 * failure transport without running it; FailedMessagesCli retries such a
 * message as its user once the user is active again.
 *
 * @internal
 */
final class TickRunsAsUserTest extends MoodleSiteTestCase
{
    #[Test]
    public function aTickRunsAsTheMessageUser(): void
    {
        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);

        $this->tick();

        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker));
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function theUserIsRestoredAfterTheMessage(): void
    {
        global $USER;

        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);
        $before = (int) $USER->id;

        $this->tick();

        self::assertSame($before, (int) $USER->id);
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker));
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function anInactiveUserGoesToTheFailureTransport(): void
    {
        global $DB;

        $user = $this->userWith([]);
        $failedBefore = $DB->count_records('local_fixtureone_failed');
        $marker = $this->queue((int) $user->id);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);

        $this->tick();

        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));
        self::assertSame($failedBefore + 1, $DB->count_records('local_fixtureone_failed'));
        $DB->delete_records_select('local_fixtureone_failed', 'id > 0');
    }

    #[Test]
    public function failedMessagesCliRetriesAMessageAsItsUser(): void
    {
        global $DB, $USER;

        // A message of a suspended user goes to the failure table on a tick.
        $user = $this->userWith([]);
        $marker = $this->queue((int) $user->id);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->tick();
        $failed = (int) $DB->get_field_sql('SELECT MAX(id) FROM {local_fixtureone_failed}');
        self::assertGreaterThan(0, $failed);
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));

        // Active again, the CLI retry runs it as that user and restores ours.
        $DB->set_field('user', 'suspended', 0, ['id' => $user->id]);
        $before = (int) $USER->id;
        $code = FailedMessagesCli::run(FixtureOne::class, ['failed_messages.php', 'messenger:failed:retry', (string) $failed], new BufferedOutput());

        self::assertSame(3, $code, 'nobody can answer here');
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker));
        self::assertTrue($DB->record_exists('local_fixtureone_failed', ['id' => $failed]));

        $code = FailedMessagesCli::run(FixtureOne::class, ['failed_messages.php', 'messenger:failed:retry', (string) $failed, '--force'], new BufferedOutput());

        self::assertSame(0, $code);
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $marker));
        self::assertSame($before, (int) $USER->id);
        self::assertFalse($DB->record_exists('local_fixtureone_failed', ['id' => $failed]));
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function theMiddlewareSitsBetweenFailedMessageProcessingAndSendMessage(): void
    {
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBus::class, $bus);

        $aggregate = (new ReflectionProperty(MessageBus::class, 'middlewareAggregate'))->getValue($bus);
        $classes = [];

        foreach ($aggregate as $middleware) {
            $classes[] = $middleware::class;
        }

        $failed = array_search(FailedMessageProcessingMiddleware::class, $classes, true);
        $context = array_search(MoodleUserContextMiddleware::class, $classes, true);
        $send = array_search(SendMessageMiddleware::class, $classes, true);

        self::assertIsInt($failed, implode(', ', $classes));
        self::assertIsInt($context, implode(', ', $classes));
        self::assertIsInt($send, implode(', ', $classes));
        self::assertLessThan($context, $failed);
        self::assertLessThan($send, $context);
    }

    #[Test]
    public function aSecondDrainInTheSameProcessSeesANewRow(): void
    {
        $user = $this->userWith([]);

        // A row of the other plugin stays queued, so Moodle's per-process
        // candidate queue is not empty after the first drain, and the number
        // of queued classes does not change when the next row arrives.
        $other = FixtureTwo::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $other);
        $other->dispatch(new FixtureCommand('other' . bin2hex(random_bytes(4))), [new UserContextStamp((int) $user->id)]);

        $first = $this->queue((int) $user->id);
        $this->tick();
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $first));

        $second = $this->queue((int) $user->id);
        $this->tick();
        self::assertSame([(int) $user->id], FixtureCommandHandler::runs('local_fixtureone', $second));

        unset_config('run_' . $first, 'local_fixtureone');
        unset_config('run_' . $second, 'local_fixtureone');
    }

    private function queue(int $userId): string
    {
        $marker = 'tick' . bin2hex(random_bytes(4));
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp($userId)]);

        return $marker;
    }

    private function tick(): void
    {
        $transport = FixtureOne::get('messenger.transport.async');
        $factory = FixtureOne::get(WorkerServices::FACTORY_ID);
        self::assertInstanceOf(MoodleAdhocTransport::class, $transport);
        self::assertInstanceOf(WorkerFactory::class, $factory);

        $transport->drain($factory, new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));
    }
}
