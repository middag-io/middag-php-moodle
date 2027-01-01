<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration;

use local_fixtureone\app\Kernel as FixtureOne;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Database\OutsideInTransactionException;
use Middag\Moodle\Database\TransactionManager;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommand;
use Middag\Moodle\Tests\Integration\Fixture\FixtureCommandHandler;
use Middag\Moodle\Tests\Integration\Fixture\MoodleSiteTestCase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A plugin that is called while Moodle has a transaction open, which is common
 * in an observer: nothing leaves from inside a transaction of the library, and a
 * message for the queue goes with the transaction of Moodle.
 *
 * @internal
 */
final class QueueInsideATransactionOfMoodleTest extends MoodleSiteTestCase
{
    #[Test]
    public function theMessageIsDeliveredAfterMoodleCommitsAndNeverBefore(): void
    {
        global $DB;

        $marker = 'commit' . bin2hex(random_bytes(4));
        $transaction = $DB->start_delegated_transaction();
        $this->dispatchInsideTheLibrary($marker);

        $cron = self::runCron();
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);

        $transaction->allow_commit();

        $cron = self::runCron();
        self::assertCount(1, FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
        unset_config('run_' . $marker, 'local_fixtureone');
    }

    #[Test]
    public function theMessageIsUndoneWithTheTransactionOfMoodle(): void
    {
        global $DB;

        $marker = 'rollback' . bin2hex(random_bytes(4));
        $transaction = $DB->start_delegated_transaction();
        $this->dispatchInsideTheLibrary($marker);

        try {
            $transaction->rollback(new RuntimeException('Moodle gave up'));
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Moodle gave up', $runtimeException->getMessage());
        }

        self::assertSame(0, $DB->count_records('task_adhoc', ['classname' => '\local_fixtureone\task\queue_task']));
        $cron = self::runCron();
        self::assertSame([], FixtureCommandHandler::runs('local_fixtureone', $marker), $cron);
    }

    #[Test]
    public function anEmailAndACallAreRefusedAndTheMessageNamesTheQueue(): void
    {
        global $DB;

        $mailer = FixtureOne::get(MailerInterface::class);
        $client = FixtureOne::get(HttpClientInterface::class);
        self::assertInstanceOf(MailerInterface::class, $mailer);
        self::assertInstanceOf(HttpClientInterface::class, $client);
        $email = (new Email())->from('sender@example.org')->to('jane@example.org')->subject('Hello')->text('Plain text');

        foreach ([static fn () => $mailer->send($email), static fn (): ResponseInterface => $client->request('GET', 'https://api.example.org/')] as $leave) {
            $transaction = $DB->start_delegated_transaction();
            $refused = null;

            (new TransactionManager())->executeAtomic(static function () use ($leave, &$refused): void {
                try {
                    $leave();
                } catch (OutsideInTransactionException $outsideInTransactionException) {
                    $refused = $outsideInTransactionException;
                }
            });
            $transaction->allow_commit();

            self::assertInstanceOf(OutsideInTransactionException::class, $refused);
            self::assertStringContainsString('send a message to a queue in the same database', $refused->getMessage());
            self::assertStringContainsString('afterCommit() would not run', $refused->getMessage());
        }
    }

    private function dispatchInsideTheLibrary(string $marker): void
    {
        $user = get_admin();
        $bus = FixtureOne::get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        (new TransactionManager())->executeAtomic(static fn (): object => $bus->dispatch(new FixtureCommand($marker), [new UserContextStamp((int) $user->id)]));
    }
}
