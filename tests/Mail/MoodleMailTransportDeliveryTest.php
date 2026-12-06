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

use Middag\Moodle\Mail\MoodleMailTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

/**
 * One `email_to_user()` call per To recipient, each to a pseudo-user. A
 * `false` result throws naming the recipient and the number already
 * delivered, and nothing further is sent.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
final class MoodleMailTransportDeliveryTest extends MailTransportTestCase
{
    #[Test]
    public function eachToRecipientGetsItsOwnCall(): void
    {
        $email = (new Email())->from('Sender <sender@example.org>')->to('jane@example.org', 'John <john@example.org>')
            ->replyTo('Support <support@example.org>')->subject('Hello')->text('Plain text')->html('<p>html</p>');

        $this->transport()->send($email);

        $sent = $this->sent();
        self::assertCount(2, $sent);
        self::assertSame('jane@example.org', $sent[0]['to']->email);
        self::assertSame('john@example.org', $sent[1]['to']->email);
        self::assertSame('John', $sent[1]['to']->firstname);
        self::assertSame('sender@example.org', $sent[0]['from']->email);
        self::assertSame('Hello', $sent[0]['subject']);
        self::assertSame('Plain text', $sent[0]['text']);
        self::assertSame('<p>html</p>', $sent[0]['html']);
        self::assertSame('support@example.org', $sent[0]['replyto']);
        self::assertSame('Support', $sent[0]['replytoname']);
    }

    #[Test]
    public function theRecipientIsAPseudoUserClonedFromTheNoReplyUser(): void
    {
        $this->transport()->send($this->email('nobody@example.org'));

        $to = $this->sent()[0]['to'];
        self::assertSame(-99, $to->id, 'the id and the other fields come from the no-reply user');
        self::assertSame('nobody@example.org', $to->email);
        self::assertSame(0, $to->emailstop);
    }

    #[Test]
    public function aMessageWithoutFromIsSentFromTheNoReplyUser(): void
    {
        // Symfony asks for a From or a Sender; a Sender alone leaves the From list empty.
        $email = (new Email())->sender('envelope@example.org')->to('jane@example.org')->subject('Hello')->text('x');

        $this->transport()->send($email);

        self::assertSame('noreply@example.test', $this->sent()[0]['from']->email);
    }

    #[Test]
    public function aFalseResultThrowsNamingTheRecipientAndTheCountAlreadyDelivered(): void
    {
        $email = $this->email('first@example.org')->addTo('second@example.org')->addTo('third@example.org');
        // The stub answers true for the first call and false for the second.
        $GLOBALS['__middag_test_email_results'] = [true, false];

        try {
            $this->transport()->send($email);
            self::fail('A false result must throw.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('second@example.org', $transportException->getMessage());
            self::assertStringContainsString('1 message(s) were already delivered', $transportException->getMessage());
            self::assertCount(2, $this->sent(), 'the third recipient gets nothing');
        } finally {
            unset($GLOBALS['__middag_test_email_results']);
        }
    }
}
