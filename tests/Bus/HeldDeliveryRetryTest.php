<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Framework\Bus\Context\FirstDispatchStamp;
use Middag\Moodle\Bus\AbstractMessengerAdhocTask;
use Middag\Moodle\Bus\FailedMessagesCli;
use Middag\Moodle\Bus\LostDelivery;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\UnreadableRows;
use Middag\Moodle\Tests\Bus\Fixture\HeldCommand;
use Middag\Moodle\Tests\Bus\Fixture\HeldCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommandHandler;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/**
 * Work that waits for a person runs when the person repeats it, however old it is.
 *
 * @internal
 */
#[CoversClass(LostDelivery::class)]
#[CoversClass(UnreadableRows::class)]
#[CoversClass(AbstractMessengerAdhocTask::class)]
#[CoversClass(MoodleAdhocTransport::class)]
#[RunTestsInSeparateProcesses]
final class HeldDeliveryRetryTest extends QueueTestCase
{
    private const int FOUR_DAYS = 4 * 86400;

    /**
     * @param array<string, string> $handler the handler tag
     */
    #[Test]
    #[DataProvider('heldRows')]
    public function aPersonRepeatsWorkThatWaited(bool $byCron, int $age, array $handler = []): void
    {
        $this->install($handler);
        $this->hold($byCron, $age);

        self::assertSame(0, HeldCommandHandler::$calls);
        self::assertSame('async', ((array) array_values($this->db->rows)[0])['transport']);
        self::assertStringContainsString('HeldCommand', $this->failures('messenger:failed:show'));

        $this->repeat();

        self::assertSame(1, HeldCommandHandler::$calls);
        self::assertSame([], $this->db->rows);
    }

    /**
     * @return iterable<string, array{0: bool, 1: int, 2?: array<string, string>}>
     */
    public static function heldRows(): iterable
    {
        yield 'by cron, one minute old' => [true, 60];

        yield 'by cron, past the deadline' => [true, self::FOUR_DAYS];

        yield 'by a tick, past the deadline' => [false, self::FOUR_DAYS];

        yield 'by cron, with a handler of one transport' => [true, self::FOUR_DAYS, ['from_transport' => 'async']];
    }

    #[Test]
    public function aRepetitionThatFailsLeavesOneRow(): void
    {
        $this->install();
        $this->hold(true, self::FOUR_DAYS);
        HeldCommandHandler::$fails = true;

        $this->repeat();
        $this->repeat();

        self::assertSame(2, HeldCommandHandler::$calls);
        self::assertCount(1, $this->db->rows);

        HeldCommandHandler::$fails = false;
        $this->repeat();

        self::assertSame(3, HeldCommandHandler::$calls);
        self::assertSame([], $this->db->rows);
    }

    /** A type that waits for nobody runs again, and the log says once that it may have run. */
    #[Test]
    #[DataProvider('lostRows')]
    public function aRowThatWasLostIsToldOnceBeforeItRunsAgain(bool $byCron, int $failDelay, int $lines): void
    {
        QueueComposition::install(extra: static function (ContainerBuilder $builder): void {
            $builder->setAlias('test.async', 'messenger.transport.async')->setPublic(true);
        });
        $task = $this->craft(new Envelope(new QueuedCommand('a')));
        $task->set_fail_delay($failDelay);
        $this->db->tasks[(int) $task->get_id()] = (object) ['firststartingtime' => 100, 'timestarted' => $failDelay === 0 ? 100 : 200];

        if ($byCron) {
            $task->execute();
            self::assertCount(1, QueuedCommandHandler::$handled);
        } else {
            $transport = PluginAKernel::container()->get('test.async');
            self::assertInstanceOf(ReceiverInterface::class, $transport);
            self::assertCount(1, [...$transport->get()]);
        }

        $told = array_values(array_filter($this->logged('warning'), static fn (string $line): bool => str_contains($line, 'may have run')));
        self::assertCount($lines, $told);

        if ($lines > 0) {
            self::assertStringContainsString('declare it with #[Delivery]', $told[0]);
            $line = array_values(array_filter(RecordingLogger::$records, static fn (array $record): bool => $record['message'] === $told[0]))[0];
            self::assertSame(QueuedCommand::class, $line['context']['class']);
        }
    }

    /**
     * @return iterable<string, array{bool, int, int}>
     */
    public static function lostRows(): iterable
    {
        yield 'by cron, lost once' => [true, 60, 1];

        yield 'by cron, lost twice' => [true, 120, 0];

        yield 'by cron, never lost' => [true, 0, 0];

        yield 'by a tick, lost once' => [false, 60, 1];
    }

    /**
     * @param array<string, string> $handler
     */
    private function install(array $handler = []): void
    {
        \define('CLI_SCRIPT', true);

        QueueComposition::install(extra: static function (ContainerBuilder $builder) use ($handler): void {
            $builder->register(HeldCommandHandler::class, HeldCommandHandler::class)->addTag('messenger.message_handler', $handler);
            $builder->setAlias('test.async', 'messenger.transport.async')->setPublic(true);
        }, routing: [HeldCommand::class => ['async']]);
    }

    /** An earlier run of the row died, and Moodle gives it back. */
    private function hold(bool $byCron, int $age): void
    {
        $task = $this->craft(new Envelope(new HeldCommand(), [new FirstDispatchStamp(time() - $age), new DelayStamp(3_600_000)]));
        $this->db->tasks[(int) $task->get_id()] = (object) ['firststartingtime' => 100, 'timestarted' => 200];

        if ($byCron) {
            $task->execute();
        } else {
            $transport = PluginAKernel::container()->get('test.async');
            self::assertInstanceOf(ReceiverInterface::class, $transport);
            self::assertSame([], [...$transport->get()]);
        }

        unset($this->db->tasks[(int) $task->get_id()]);
        self::assertCount(1, $this->db->rows);
    }

    private function repeat(): void
    {
        foreach (array_keys($this->db->rows) as $id) {
            $this->failures('messenger:failed:retry', (string) $id, '--force');
        }
    }

    private function failures(string ...$arguments): string
    {
        $output = new BufferedOutput();
        FailedMessagesCli::run(PluginAKernel::class, ['failed_messages.php', ...array_values($arguments)], $output);

        return $output->fetch();
    }
}
