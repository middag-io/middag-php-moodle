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

use Middag\Framework\Mail\RefusedRecipientsException;
use Middag\Moodle\Mail\MoodleMailTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;

/**
 * Only an `Email` is sent. A Cc, a Bcc or an envelope-only recipient is
 * refused with the address named, and nothing is sent.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
final class MoodleMailTransportRecipientsTest extends MailTransportTestCase
{
    #[Test]
    public function onlyAnEmailIsSent(): void
    {
        try {
            $this->transport()->send(new RawMessage("Subject: x\r\n\r\nbody"), new Envelope(new Address('sender@example.org'), [new Address('jane@example.org')]));
            self::fail('A message that is not an Email must be refused.');
        } catch (TransportException) {
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function aCcIsRefusedWithTheAddressNamed(): void
    {
        try {
            $this->transport()->send($this->email()->cc('copy@example.org'));
            self::fail('The recipient must be refused.');
        } catch (RefusedRecipientsException $refusedRecipientsException) {
            self::assertSame(['copy@example.org'], $this->addresses($refusedRecipientsException->refused));
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function aBccIsRefusedWithTheAddressNamed(): void
    {
        try {
            $this->transport()->send($this->email()->bcc('hidden@example.org'));
            self::fail('The recipient must be refused.');
        } catch (RefusedRecipientsException $refusedRecipientsException) {
            self::assertSame(['hidden@example.org'], $this->addresses($refusedRecipientsException->refused));
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function aCcIsRefusedEvenWhenTheEnvelopeLeavesItOut(): void
    {
        $email = $this->email()->cc('copy@example.org');
        $envelope = new Envelope(new Address('sender@example.org'), [new Address('jane@example.org')]);

        try {
            $this->transport()->send($email, $envelope);
            self::fail('A Cc header must be refused, not dropped.');
        } catch (RefusedRecipientsException $refusedRecipientsException) {
            self::assertSame(['copy@example.org'], $this->addresses($refusedRecipientsException->refused));
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function anEnvelopeOnlyRecipientIsRefusedWithTheAddressNamed(): void
    {
        $envelope = new Envelope(new Address('sender@example.org'), [new Address('jane@example.org'), new Address('outsider@example.org')]);

        try {
            $this->transport()->send($this->email(), $envelope);
            self::fail('A recipient that is not a To address must be refused.');
        } catch (RefusedRecipientsException $refusedRecipientsException) {
            self::assertSame(['outsider@example.org'], $this->addresses($refusedRecipientsException->refused));
            self::assertSame([], $this->sent(), 'Nothing may be sent, not even to the To address.');
        }
    }

    /**
     * @param list<Address> $addresses
     *
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(static fn (Address $address): string => $address->getAddress(), $addresses));
    }
}
