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
    public function anAttachmentGivenAsDataArrivesAsAFileOfTheRequestDirectory(): void
    {
        $this->transport()->send($this->email()->attach('#7 Printer on fire', '../ticket-7.txt', 'text/plain'));

        $sent = $GLOBALS['__middag_test_emails'][0] ?? null;
        self::assertIsArray($sent);
        $path = (string) $sent['attachment'];

        self::assertStringStartsWith($this->tempdir . '/requestdir/', $path, 'under the temp directory, in a request directory');
        self::assertStringNotContainsString('..', $path);
        self::assertSame('#7 Printer on fire', file_get_contents($path));
        self::assertSame('ticket-7.txt', basename($path));
        self::assertSame('ticket-7.txt', $sent['attachname'], 'the name the message gave, without a directory part');
    }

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
        self::assertSame(-10, $to->id, 'the non-account no-reply id');
        self::assertSame(1, $to->maildisplay, 'the other fields come from the no-reply user');
        self::assertSame('nobody@example.org', $to->email);
        self::assertSame(0, $to->emailstop);
    }

    #[Test]
    public function aNologinOrSuspendedNoReplyAccountStillDelivers(): void
    {
        $GLOBALS['__middag_test_noreply_user'] = (object) ['id' => 7, 'email' => 'noreply@example.test', 'firstname' => 'No reply', 'lastname' => '', 'maildisplay' => 1, 'emailstop' => 1, 'deleted' => 1, 'auth' => 'nologin', 'suspended' => 1, 'mailformat' => 0];

        try {
            $this->transport()->send($this->email('nobody@example.org'));
        } finally {
            unset($GLOBALS['__middag_test_noreply_user']);
        }

        $to = $this->sent()[0]['to'];
        self::assertSame(-10, $to->id, 'the id of the real no-reply account is not used');
        self::assertSame('manual', $to->auth, 'email_to_user() sends nothing to a nologin user');
        self::assertSame(0, $to->suspended, 'email_to_user() sends nothing to a suspended user');
        self::assertSame(0, $to->deleted);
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
