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

use Middag\Framework\Bus\Context\Impersonation;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Bus\Contract\UserContextResolverInterface;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Exception\LoginAsDispatchException;
use Middag\Moodle\Tests\Bus\Fixture\FollowUpHandler;
use Middag\Moodle\Tests\Bus\Fixture\HeldCommand;
use Middag\Moodle\Tests\Bus\Fixture\LiveAdhocQueue;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueuedCommand;
use Middag\Moodle\Tests\Bus\Fixture\QueueTask;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Work that cron runs for a login-as sends more work: it stays within the limit.
 *
 * @internal
 */
#[CoversClass(MoodleAdhocTransport::class)]
#[RunTestsInSeparateProcesses]
final class LoginAsFollowUpTest extends QueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        \define('CLI_SCRIPT', true);
        $GLOBALS['__middag_test_cron_sets_user'] = true;

        QueueComposition::install(extra: static function (ContainerBuilder $builder): void {
            $builder->register(UserContextResolverInterface::class, MoodleUserContext::class);
            $builder->register(FollowUpHandler::class, FollowUpHandler::class)->addTag('messenger.message_handler');
        }, routing: [QueuedCommand::class => ['async'], HeldCommand::class => ['async']]);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_cron_sets_user']);

        parent::tearDown();
    }

    #[Test]
    public function workSentWithNoStampKeepsTheLimit(): void
    {
        $stamp = $this->envelopeOf($this->followUpWith([])[0])->last(UserContextStamp::class);

        self::assertNull(FollowUpHandler::$refusal);
        self::assertSame(5, $stamp?->getUserId());
        self::assertSame(['context' => 30], $stamp->getImpersonation()?->limit);
    }

    #[Test]
    public function aStampWrittenByHandDoesNotLoseTheLimit(): void
    {
        self::assertSame([], $this->followUpWith([new UserContextStamp(5)]));
        self::assertInstanceOf(LoginAsDispatchException::class, FollowUpHandler::$refusal);
    }

    #[Test]
    public function aStampWithAnotherLimitIsRefused(): void
    {
        self::assertSame([], $this->followUpWith([new UserContextStamp(5, new Impersonation(2, ['context' => 1]))]));
        self::assertInstanceOf(LoginAsDispatchException::class, FollowUpHandler::$refusal);
    }

    #[Test]
    public function workForNoUserIsQueued(): void
    {
        self::assertCount(1, $this->followUpWith([new UserContextStamp(null)]));
    }

    /**
     * The rows that the handler of a login-as queues when it sends one more message.
     *
     * @param list<StampInterface> $stamps
     *
     * @return list<QueueTask>
     */
    private function followUpWith(array $stamps): array
    {
        FollowUpHandler::$stamps = $stamps;
        $task = $this->craft(new Envelope(new HeldCommand(), [new UserContextStamp(5, new Impersonation(2, ['context' => 30]))]));
        $before = LiveAdhocQueue::ids();

        $task->execute();

        self::assertSame(1, FollowUpHandler::$calls);

        return array_map(static fn (int $id): QueueTask => LiveAdhocQueue::$rows[$id], array_values(array_diff(LiveAdhocQueue::ids(), $before)));
    }
}
