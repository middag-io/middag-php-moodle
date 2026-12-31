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

use LogicException;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\DependencyInjection\MessengerConsoleCommands;
use Middag\Moodle\Bus\FailedMessagesCli;
use Middag\Moodle\Bus\GivenUpTasks;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Bus\UnreadableRows;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\SentToFailureTransportStamp;

/**
 * `FailedMessagesCli` runs show, retry and remove over the kernel it receives
 * and reads only host entries, including the three command ids; a retry runs
 * the message as its user.
 *
 * @internal
 */
#[CoversClass(FailedMessagesCli::class)]
#[RunTestsInSeparateProcesses]
#[CoversClass(GivenUpTasks::class)]
#[CoversClass(UnreadableRows::class)]
final class FailedMessagesCliTest extends QueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_cron_sets_user'] = true;
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cron_sets_user'], $GLOBALS['__middag_test_cron_user']);

        parent::tearDown();
    }

    #[Test]
    public function retryHandlesTheMessageAndDeletesTheRow(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('again');

        $code = $this->cli(['messenger:failed:retry', '1', '--force']);

        self::assertSame(0, $code);
        self::assertSame(['again'], QueuedCommandHandler::$handled);
        self::assertSame([], $this->db->rows, 'a retried row leaves the table');
    }

    #[Test]
    public function retryRunsAsTheMessageUser(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('mine', new UserContextStamp(5));

        global $USER;
        self::assertSame(0, $USER->id);

        $this->cli(['messenger:failed:retry', '1', '--force']);

        self::assertSame([5], QueuedCommandHandler::$users, 'the handler ran as the user of the message');
        self::assertSame(0, $GLOBALS['USER']->id, 'the previous user is back');
    }

    #[Test]
    public function aMessageOfAnInactiveUserIsNotHandled(): void
    {
        \define('CLI_SCRIPT', true);
        $GLOBALS['__middag_test_inactive_users'] = [5];
        $this->failed('mine', new UserContextStamp(5));

        $this->cli(['messenger:failed:retry', '1', '--force']);

        self::assertSame([], QueuedCommandHandler::$handled, 'no handler ran for an inactive user');
    }

    #[Test]
    public function aRemovalThatNobodyConfirmsKeepsTheMessage(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('kept');

        self::assertSame(3, $this->cli(['messenger:failed:remove', '--class-filter=' . QueuedCommand::class]));
        self::assertSame(3, $this->cli(['messenger:failed:remove', '1']));
        self::assertCount(1, $this->db->rows);

        self::assertSame(0, $this->cli(['messenger:failed:remove', '1', '--force']));
        self::assertCount(0, $this->db->rows);
    }

    #[Test]
    public function aRepeatThatNobodyConfirmsRunsNothing(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('kept');

        self::assertSame(3, $this->cli(['messenger:failed:retry', '1'], $output));
        self::assertStringContainsString('--force', (string) $output);
        self::assertSame(1, $this->cli(['messenger:failed:retry']), 'all of them, with no id');
        self::assertSame([], QueuedCommandHandler::$handled);
        self::assertCount(1, $this->db->rows);
    }

    #[Test]
    #[TestWith(['messenger:failed:show', MessengerConsoleCommands::FAILED_SHOW])]
    #[TestWith(['messenger:failed:retry', MessengerConsoleCommands::FAILED_RETRY])]
    #[TestWith(['messenger:failed:remove', MessengerConsoleCommands::FAILED_REMOVE])]
    public function theThreeCommandsUseTheConsoleOfTheLibrary(string $name, string $id): void
    {
        \define('CLI_SCRIPT', true);

        self::assertSame(2, $this->cli([$name, '--no-such-option']));

        $command = PluginAKernel::get($id);
        self::assertInstanceOf(Command::class, $command);
        $command->setCode(static fn (): int => throw new RuntimeException('No answer from https://robot:hunter2@service.example.test/v1.'));

        self::assertSame(1, $this->cli([$name], $output));
        self::assertStringContainsString('service.example.test', (string) $output);
        self::assertStringNotContainsString('hunter2', (string) $output);
    }

    #[Test]
    public function retryOfEveryMessageEndsWhenTheHandlerKeepsFailing(): void
    {
        \define('CLI_SCRIPT', true);
        $this->db->insertLimit = 20;
        $this->failed('stubborn', mode: QueuedCommand::FAIL);

        $code = $this->cli(['messenger:failed:retry', '--force']);

        self::assertSame(0, $code);
        self::assertSame(['stubborn'], QueuedCommandHandler::$handled, 'the message ran once and waits for its delay');
        self::assertCount(1, $this->db->rows, 'the message is still kept as failed');

        $row = array_values($this->db->rows)[0];
        self::assertGreaterThan($row->timecreated, $row->availableat, 'the resent message is delayed');
    }

    #[Test]
    public function showListsTheFailedMessage(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('listed');

        $output = '';
        $code = $this->cli(['messenger:failed:show'], $output);

        self::assertSame(0, $code);
        self::assertStringContainsString('QueuedCommand', $output);
        self::assertStringContainsString('--transport=failed', $output, 'the output names the failure transport');
    }

    #[Test]
    public function showSaysWhereTheUnreadableRowsAre(): void
    {
        \define('CLI_SCRIPT', true);

        $output = '';
        $this->cli(['messenger:failed:show'], $output);

        self::assertStringContainsString('it is in the table', (string) $output);
    }

    #[Test]
    public function removeDeletesTheRow(): void
    {
        \define('CLI_SCRIPT', true);
        $this->failed('gone');

        $code = $this->cli(['messenger:failed:remove', '1', '--force']);

        self::assertSame(0, $code);
        self::assertSame([], $this->db->rows);
        self::assertSame([], QueuedCommandHandler::$handled, 'remove runs no handler');
    }

    #[Test]
    public function theCommandIdsAreHostEntries(): void
    {
        foreach ([MessengerConsoleCommands::FAILED_SHOW, MessengerConsoleCommands::FAILED_RETRY, MessengerConsoleCommands::FAILED_REMOVE] as $id) {
            self::assertInstanceOf(Command::class, PluginAKernel::get($id));
        }

        self::assertSame('console.command.messenger_failed_messages_retry', MessengerConsoleCommands::FAILED_RETRY);
        self::assertSame('console.command.messenger_failed_messages_show', MessengerConsoleCommands::FAILED_SHOW);
        self::assertSame('console.command.messenger_failed_messages_remove', MessengerConsoleCommands::FAILED_REMOVE);
    }

    #[Test]
    #[RunInSeparateProcess]
    public function itRunsOnlyInACliScript(): void
    {
        self::assertFalse(\defined('CLI_SCRIPT'));

        $this->expectException(LogicException::class);

        FailedMessagesCli::run(PluginAKernel::class, ['failed_messages.php', 'messenger:failed:show']);
    }

    /** A failed message in the consumer's table, as the failure listener keeps it. */
    private function failed(string $value, ?UserContextStamp $user = null, string $mode = QueuedCommand::OK): void
    {
        $stamps = [new SentToFailureTransportStamp('async')];

        if ($user instanceof UserContextStamp) {
            $stamps[] = $user;
        }

        (new MoodleFailureTransport('local_plugina_failed'))->send(new Envelope(new QueuedCommand($value, $mode), $stamps));
    }

    /**
     * @param list<string> $arguments
     */
    private function cli(array $arguments, ?string &$output = null): int
    {
        $buffer = new BufferedOutput();

        try {
            return FailedMessagesCli::run(PluginAKernel::class, ['failed_messages.php', ...$arguments], $buffer);
        } finally {
            $output = $buffer->fetch();
        }
    }
}
