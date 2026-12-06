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

/**
 * An attachment under `$CFG->dirroot` is refused, where Moodle would take it,
 * and `..` is refused, where Moodle would replace the attachment with an
 * error text. Only the data and temp directories are allowed.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
final class MoodleMailTransportAttachmentPathsTest extends MailTransportTestCase
{
    #[Test]
    public function anAttachmentUnderTheCodeDirectoryIsRefused(): void
    {
        $path = $this->file($this->dirroot, 'config.php');

        try {
            $this->transport()->send($this->email()->attachFromPath($path));
            self::fail('The code directory must be refused.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('outside the Moodle data and temp directories', $transportException->getMessage());
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function dotDotIsRefusedNotReplaced(): void
    {
        $path = $this->file($this->dataroot . '/exports');

        try {
            $this->transport()->send($this->email()->attachFromPath($this->dataroot . '/exports/../exports/report.pdf'));
            self::fail('A path with dot dot must be refused.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('contains ".."', $transportException->getMessage());
            self::assertFileExists($path);
            self::assertSame([], $this->sent(), 'Moodle would have sent an error attachment; the transport sends nothing.');
        }
    }

    #[Test]
    public function theDataAndTheTempDirectoriesAreAllowed(): void
    {
        $this->transport()->send($this->email()->attachFromPath($this->file($this->dataroot . '/exports', 'a.pdf')));
        $this->transport()->send($this->email()->attachFromPath($this->file($this->tempdir, 'b.pdf')));

        self::assertCount(2, $this->sent());
    }

    #[Test]
    public function aLinkThatLeavesTheAllowedDirectoriesIsRefused(): void
    {
        $target = $this->file($this->dirroot, 'config.php');
        $link = $this->dataroot . '/exports/innocent.pdf';
        symlink($target, $link);

        try {
            $this->transport()->send($this->email()->attachFromPath($link));
            self::fail('A link into the code directory must be refused.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('resolves outside', $transportException->getMessage());
            self::assertSame([], $this->sent());
        }
    }

    #[Test]
    public function aPathBesideTheDataDirectoryWithTheSamePrefixIsRefused(): void
    {
        $sibling = $this->dataroot . '-other';
        mkdir($sibling);

        try {
            $this->transport()->send($this->email()->attachFromPath($this->file($sibling)));
            self::fail('A sibling directory must be refused.');
        } catch (TransportException) {
            self::assertSame([], $this->sent());
        } finally {
            unlink($sibling . '/report.pdf');
            rmdir($sibling);
        }
    }

    #[Test]
    public function aMissingAttachmentIsRefused(): void
    {
        try {
            $this->transport()->send($this->email()->attachFromPath($this->dataroot . '/exports/missing.pdf'));
            self::fail('A missing file must be refused: email_to_user() would drop it silently.');
        } catch (TransportException $transportException) {
            self::assertStringContainsString('not a readable file', $transportException->getMessage());
            self::assertSame([], $this->sent());
        }
    }
}
