<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Mail;

use Middag\Framework\Database\OutsideInTransactionException;
use Middag\Framework\Mail\MailDestination;
use Middag\Framework\Mail\UnsendableEmailException;
use Middag\Moodle\Database\MoodleConnectionAdapter;
use Middag\Moodle\Database\TransactionManager;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Tests\Bus\Fixture\QueueComposition;
use Middag\Moodle\Tests\Bus\Fixture\QueueTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\PluginAKernel;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use moodle_database;
use moodle_transaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * The `MailerInterface` of a plugin has what the framework asks of every e-mail,
 * over the mail of the site.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
#[CoversClass(MoodleBootstrap::class)]
#[RunTestsInSeparateProcesses]
final class MailOfThePluginTest extends QueueTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['__middag_test_emails'] = [];
        $GLOBALS['DB'] = $this->database(false);
    }

    #[Test]
    public function aMessageThatWasTakenLeavesOneLineWithNeitherTheAddressNorTheSubject(): void
    {
        $this->mailer()->send($this->email());

        self::assertCount(1, $GLOBALS['__middag_test_emails']);
        self::assertCount(1, $this->lines('was accepted'));
        self::assertStringNotContainsString('jane@example.org', (string) json_encode($this->lines('was accepted')));
        self::assertStringNotContainsString('Hello', (string) json_encode($this->lines('was accepted')));
    }

    #[Test]
    public function withTheMailOfTheSiteOffAMessageIsDroppedAndTheLogSaysIt(): void
    {
        global $CFG;
        $mailer = $this->mailer();
        $CFG->noemailever = 1;

        try {
            $mailer->send($this->email());
        } finally {
            unset($CFG->noemailever);
        }

        self::assertSame([], $GLOBALS['__middag_test_emails']);
        self::assertSame([], $this->lines('was accepted'));
        self::assertCount(1, $this->lines('was dropped'));
        self::assertSame('warning', $this->lines('was dropped')[0]['level']);
        self::assertStringNotContainsString('jane@example.org', (string) json_encode($this->lines('was dropped')));
    }

    #[Test]
    public function aLineBreakInTheSubjectIsRefused(): void
    {
        $mailer = $this->mailer();

        $this->expectException(UnsendableEmailException::class);
        $mailer->send($this->email()->subject("Hello\r\nBcc: other@example.org"));
    }

    #[Test]
    public function outOfProductionAMessageGoesToTheDeclaredAddress(): void
    {
        $this->mailer(static function (ContainerBuilder $builder): void {
            $builder->register(MailDestination::class, MailDestination::class)->setFactory([MailDestination::class, 'only'])->setArguments(['team@example.org']);
        })->send($this->email());

        self::assertSame(['team@example.org'], array_map(static fn (array $sent): string => $sent['to']->email, $GLOBALS['__middag_test_emails']));
    }

    #[Test]
    #[DataProvider('transactions')]
    public function insideATransactionOfTheLibraryAMessageIsRefusedAlsoWhenTheHostOpenedTheFirst(string $entry, bool $isInsideOneOfTheHost): void
    {
        $GLOBALS['DB'] = $this->database($isInsideOneOfTheHost);
        $mailer = $this->mailer();

        try {
            $answer = match ($entry) {
                'transaction' => (new MoodleConnectionAdapter($GLOBALS['DB'], 'local_plugina', null, []))->transaction(fn () => $mailer->send($this->email())),
                'executeAtomic' => (new TransactionManager())->executeAtomic(fn () => $mailer->send($this->email())),
                default => (new TransactionManager())->executeGraceful(fn () => $mailer->send($this->email())),
            };
        } catch (OutsideInTransactionException $outsideInTransactionException) {
            $answer = $outsideInTransactionException;
        }

        self::assertInstanceOf(OutsideInTransactionException::class, $answer);
        self::assertSame($isInsideOneOfTheHost, str_contains($answer->getMessage(), 'afterCommit() would not run'), $answer->getMessage());
        self::assertSame([], $GLOBALS['__middag_test_emails']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function transactions(): iterable
    {
        foreach (['transaction', 'executeAtomic', 'executeGraceful'] as $entry) {
            yield $entry => [$entry, false];

            yield $entry . ' inside one of the host' => [$entry, true];
        }
    }

    private function database(bool $started): moodle_database
    {
        return new class($started) extends moodle_database {
            public function __construct(private bool $started) {}

            public function is_transaction_started(): bool
            {
                return $this->started;
            }

            public function start_delegated_transaction()
            {
                return new moodle_transaction();
            }

            public function rollback_delegated_transaction($transaction, $e): void {}
        };
    }

    private function mailer(?callable $extra = null): MailerInterface
    {
        QueueComposition::install(extra: static function (ContainerBuilder $builder) use ($extra): void {
            $builder->setAlias('test.mailer', MailerInterface::class)->setPublic(true);
            $extra === null ?: $extra($builder);
        });

        $mailer = PluginAKernel::container()->get('test.mailer');
        self::assertInstanceOf(MailerInterface::class, $mailer);

        return $mailer;
    }

    private function email(): Email
    {
        return (new Email())->from('sender@example.org')->to('jane@example.org')->subject('Hello')->text('Plain text');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(string $text): array
    {
        return array_values(array_filter(RecordingLogger::$records, static fn (array $record): bool => str_contains((string) $record['message'], $text)));
    }
}
