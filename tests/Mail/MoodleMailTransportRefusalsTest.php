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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

/**
 * What `email_to_user()` cannot do is refused before anything is sent: more
 * than one attachment, a part that is not a file, `..`, a path outside the
 * data and temp directories, a `cid:` part, two From and two Reply-To
 * addresses.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
final class MoodleMailTransportRefusalsTest extends MailTransportTestCase
{
    #[Test]
    #[DataProvider('refusedMessages')]
    public function itIsRefusedBeforeSending(callable $build, string $message): void
    {
        $email = $build($this);

        try {
            $this->transport()->send($email);
            self::fail('The message must be refused.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString($message, $transportException->getMessage());
            self::assertSame([], $this->sent());
        }
    }

    /**
     * @return iterable<string, array{callable(self): Email, string}>
     */
    public static function refusedMessages(): iterable
    {
        yield 'two attachments' => [
            static fn (self $test): Email => $test->email()
                ->attachFromPath($test->file($test->dataroot . '/exports', 'a.pdf'))
                ->attachFromPath($test->file($test->dataroot . '/exports', 'b.pdf')),
            'at most one attachment',
        ];

        yield 'an attachment that is not a file' => [
            static fn (self $test): Email => $test->email()->attach('bytes', 'report.txt', 'text/plain'),
            'not backed by a file',
        ];

        yield 'a path with dot dot' => [
            static fn (self $test): Email => $test->email()->attachFromPath($test->file($test->dataroot . '/exports') . '/../exports/report.pdf'),
            'contains ".."',
        ];

        yield 'a path outside the data and temp directories' => [
            static fn (self $test): Email => $test->email()->attachFromPath($test->file(sys_get_temp_dir(), 'middag-outside-' . bin2hex(random_bytes(4)) . '.txt')),
            'outside the Moodle data and temp directories',
        ];

        yield 'an inline part' => [
            static fn (self $test): Email => $test->email()->embedFromPath($test->file($test->dataroot . '/exports', 'logo.png'), 'logo'),
            'cid:',
        ];

        yield 'a part referenced as cid in the html' => [
            static fn (self $test): Email => $test->email()->html('<img src="cid:logo.png">')->attachFromPath($test->file($test->dataroot . '/exports', 'logo.png')),
            'cid:',
        ];

        yield 'two From addresses' => [
            static fn (self $test): Email => $test->email()->addFrom('second@example.org'),
            'one From address',
        ];

        yield 'two Reply-To addresses' => [
            static fn (self $test): Email => $test->email()->replyTo('a@example.org', 'b@example.org'),
            'one Reply-To address',
        ];
    }

    #[Test]
    public function aMessageWithinTheLimitsIsSent(): void
    {
        $path = $this->file($this->dataroot . '/exports');

        $this->transport()->send($this->email()->attachFromPath($path, 'Quarterly.pdf'));

        self::assertCount(1, $this->sent());
        self::assertSame($path, $this->sent()[0]['attachment']);
        self::assertSame('Quarterly.pdf', $this->sent()[0]['attachname']);
    }
}
