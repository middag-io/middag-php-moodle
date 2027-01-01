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

use LogicException;
use Middag\Framework\Observability\Contract\ErrorReporterInterface;
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Bus\TaskFailure;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\PingTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Bus\Fixture\RecordingErrorReporter;
use Middag\Moodle\Tests\Bus\Fixture\RecurringFixture;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPing;
use Middag\Moodle\Tests\Bus\Fixture\RecurringPingHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Throwable;

/**
 * The recurring task dispatches the declared command, routing decides inline or
 * queued, and a handler failure fails the task with the nested exception.
 *
 * @internal
 */
#[CoversClass(AbstractRecurringCommandTask::class)]
#[CoversClass(TaskFailure::class)]
#[RunTestsInSeparateProcesses]
final class AbstractRecurringCommandTaskTest extends QueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecurringPingHandler::reset();
    }

    #[Test]
    public function itDispatchesTheDeclaredCommandInline(): void
    {
        (new PingTask())->execute();

        self::assertSame(1, RecurringPingHandler::$runs);
        self::assertSame([], LiveAdhocQueue::ids(), 'nothing was queued');
    }

    #[Test]
    public function anInlineHandlerRunsAsNoUserAndTheCronUserIsPutBack(): void
    {
        // Cron runs a scheduled task as the cron user, the administrator.
        $cron = (object) ['id' => 2];
        $GLOBALS['USER'] = $cron;

        (new PingTask())->execute();

        self::assertSame([0], RecurringPingHandler::$users, 'system work runs as no user');
        self::assertSame($cron, $GLOBALS['USER']);
    }

    #[Test]
    public function theCronUserIsPutBackWhenTheHandlerFails(): void
    {
        $cron = (object) ['id' => 2];
        $GLOBALS['USER'] = $cron;
        RecurringPingHandler::$fail = true;

        try {
            (new PingTask())->execute();
            self::fail('The task must fail.');
        } catch (RuntimeException) {
            self::assertSame($cron, $GLOBALS['USER']);
        }
    }

    #[Test]
    public function aFailureReachesTheToolOfErrorsOnce(): void
    {
        QueueComposition::install(extra: static function (ContainerBuilder $builder): void {
            $builder->register(ErrorReporterInterface::class, RecordingErrorReporter::class);
        });

        (new PingTask())->execute();
        self::assertSame([], RecordingErrorReporter::$reports);

        RecurringPingHandler::$fail = true;

        try {
            (new PingTask())->execute();
            self::fail('The task must fail.');
        } catch (RuntimeException) {
            self::assertCount(1, RecordingErrorReporter::$reports);
            [$error, $context] = RecordingErrorReporter::$reports[0];
            self::assertNotInstanceOf(HandlerFailedException::class, $error);
            self::assertSame('work_failed', $context['error']['code'] ?? null);
        }
    }

    #[Test]
    public function aQueuedCommandCarriesAnExplicitNullUserStamp(): void
    {
        QueueComposition::install(routing: [RecurringPing::class => ['async']]);

        (new PingTask())->execute();

        $ids = LiveAdhocQueue::ids();
        self::assertCount(1, $ids);
        $data = json_decode((string) LiveAdhocQueue::$rows[$ids[0]]->get_custom_data_as_string(), true);
        self::assertIsArray($data);
        self::assertSame('[{"userId":null}]', $data['headers']['X-Message-Stamp-user-context'] ?? null);
    }

    #[Test]
    public function routingDecidesWhetherItIsQueued(): void
    {
        QueueComposition::install(routing: [RecurringPing::class => ['async']]);

        (new PingTask())->execute();

        self::assertSame(0, RecurringPingHandler::$runs, 'the command was queued, not run');
        self::assertCount(1, LiveAdhocQueue::ids());
    }

    #[Test]
    public function aHandlerFailureFailsTheTaskWithAReferenceInPlaceOfTheText(): void
    {
        RecurringPingHandler::$fail = true;

        try {
            (new PingTask())->execute();
            self::fail('The task must fail.');
        } catch (RuntimeException $runtimeException) {
            // Moodle writes this message in the log of the task.
            self::assertMatchesRegularExpression(
                '/^The recurring command ' . preg_quote(RecurringPing::class, '/') . ' failed \(RuntimeException\)\. The detail is in the log, under the reference ([0-9a-f]{12})\.$/D',
                $runtimeException->getMessage(),
                'the real class, not the Messenger wrapper',
            );
            self::assertNotInstanceOf(Throwable::class, $runtimeException->getPrevious());
        }

        $logged = $this->logged('error');
        self::assertCount(1, $logged);
        self::assertStringContainsString('ping failed', $logged[0]);
        self::assertStringContainsString(substr($runtimeException->getMessage(), -13, 12), $logged[0]);
        self::assertStringNotContainsString('s3cr3t', $logged[0]);
    }

    #[Test]
    public function aFailedSendOfAQueuedCommandFailsTheTaskTheSameWay(): void
    {
        QueueComposition::install(routing: [RecurringPing::class => ['async']]);
        LiveAdhocQueue::$refuse = true;

        try {
            (new PingTask())->execute();
            self::fail('The task must fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertStringContainsString(TransportException::class, $runtimeException->getMessage());
            self::assertStringContainsString('under the reference', $runtimeException->getMessage());
        }
    }

    #[Test]
    public function aCommandThatTheCatalogDoesNotHoldIsRefused(): void
    {
        $task = RecurringFixture::task("cron: '* * * * *'");

        $this->expectException(LogicException::class);

        (new $task())->execute();
    }
}
