<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Mail;

use core\user as core_user;
use Middag\Framework\Mail\RefusedRecipientsException;
use Middag\Framework\Mail\Transport\AbstractHostTransport;
use stdClass;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;

/**
 * The Symfony mailer transport of Moodle: it hands an {@see Email} to
 * `email_to_user()`, one call per To recipient.
 *
 * The framework's checks run first (the message must be an `Email`, every
 * envelope recipient must be accepted, no subject or header value carries a CR
 * or LF). On top of them this transport refuses, before anything is sent,
 * what `email_to_user()` cannot do and would otherwise drop or rewrite
 * silently:
 *
 * - a Cc, a Bcc or an envelope-only recipient (it has no Cc or Bcc);
 * - more than one attachment (it has one `$attachment`);
 * - an attachment from a path that contains `..`, or that lies outside
 *   `$CFG->dataroot` and `$CFG->tempdir`. Moodle also allows
 *   `$CFG->dirroot` and the cache directories; the transport narrows the list
 *   because the code directory holds `config.php`, and refuses `..` where
 *   Moodle replaces the attachment with an error text;
 * - an inline part referenced as `cid:` (it cannot embed);
 * - more than one From or Reply-To address (it takes one of each).
 *
 * Each recipient is a pseudo-user cloned from the no-reply user, so any
 * address works without a Moodle account. A `false` result of
 * `email_to_user()` throws a {@see RefusedRecipientsException} and sends
 * nothing further: Moodle does not say why, so the recipient that failed and
 * the ones not tried are `unknown`, and the ones before are `delivered`.
 * The mail events come from `AbstractTransport::send()`.
 *
 * With the mail of the site off (`$CFG->noemailever`), a message is dropped and
 * leaves one warning in the log. With `$CFG->divertallemailsto`, Moodle itself
 * sends it to the address of the site.
 *
 * @internal
 */
final class MoodleMailTransport extends AbstractHostTransport
{
    public function __toString(): string
    {
        // The name of a transport that sends nothing, which the framework reads.
        return $this->isOff() ? 'null://moodle' : 'moodle://email_to_user';
    }

    /**
     * The To addresses. A Cc or a Bcc is refused, and listed in `refused`.
     *
     * @return list<Address>
     */
    protected function acceptedRecipients(Email $email): array
    {
        $refused = array_values([...$email->getCc(), ...$email->getBcc()]);

        if ($refused !== []) {
            throw new RefusedRecipientsException($refused, reason: 'email_to_user() has no Cc or Bcc.');
        }

        return array_values($email->getTo());
    }

    protected function deliver(Email $email, Envelope $envelope): void
    {
        if ($this->isOff()) {
            // email_to_user() would answer that it sent it.
            $id = $email->getHeaders()->get('Message-ID')?->getBody();
            $this->getLogger()->warning('An e-mail was dropped: the site sends none ($CFG->noemailever). Message {message_id}, for {recipients} recipient(s).', [
                'message_id' => implode(',', (array) ($id ?? 'unknown')),
                'recipients' => count($envelope->getRecipients()),
            ]);

            return;
        }

        $from = $email->getFrom();
        $replyTo = $email->getReplyTo();

        if (count($from) > 1) {
            throw new TransportException('email_to_user() takes one From address.');
        }

        if (count($replyTo) > 1) {
            throw new TransportException('email_to_user() takes one Reply-To address.');
        }

        [$attachment, $attachname, $temporary] = $this->attachment($email);

        $sender = $from === [] ? core_user::get_noreply_user() : $this->pseudoUser($from[0]);
        $replyToAddress = $replyTo === [] ? '' : $replyTo[0]->getAddress();
        $replyToName = $replyTo === [] ? '' : $replyTo[0]->getName();
        $html = $this->text($email->getHtmlBody());
        $text = $this->text($email->getTextBody()) ?? html_entity_decode(strip_tags((string) $html), ENT_QUOTES);
        // email_to_user() reads the text as HTML, and takes "<ana@example.org>" for a tag.
        $text = htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE);
        $subject = (string) $email->getSubject();

        try {
            $this->sendToEach($envelope, $sender, $subject, $text, $html, $attachment, $attachname, $replyToAddress, $replyToName);
        } finally {
            if ($temporary) {
                // The request directory goes when the request ends; under cron
                // or a bulk send that is the end of the process, so the file
                // goes now.
                @unlink($attachment);
                @rmdir(\dirname($attachment));
            }
        }
    }

    private function isOff(): bool
    {
        global $CFG;

        return !empty($CFG->noemailever);
    }

    private function sendToEach(Envelope $envelope, object $sender, string $subject, string $text, ?string $html, string $attachment, string $attachname, string $replyToAddress, string $replyToName): void
    {
        $recipients = array_values($envelope->getRecipients());

        foreach ($recipients as $index => $recipient) {
            $sent = email_to_user(
                $this->pseudoUser($recipient),
                $sender,
                $subject,
                $text,
                $html ?? '',
                $attachment,
                $attachname,
                true,
                $replyToAddress,
                $replyToName,
            );

            if (!$sent) {
                throw new RefusedRecipientsException(
                    [],
                    array_slice($recipients, 0, $index),
                    array_slice($recipients, $index),
                    'email_to_user() failed.',
                );
            }
        }
    }

    /**
     * The one attachment as `[path, name, temporary]`, or empty strings for
     * none; `temporary` is true for a file written from data, which the
     * transport removes after the send.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private function attachment(Email $email): array
    {
        $parts = $email->getAttachments();
        $html = $this->text($email->getHtmlBody()) ?? '';

        foreach ($parts as $part) {
            if ($part->getDisposition() === 'inline' || $part->hasContentId() || ($part->getName() !== null && str_contains($html, 'cid:' . $part->getName()))) {
                throw new TransportException(sprintf('email_to_user() cannot embed "%s" as a cid: part; attach the file normally or use another transport.', $part->getName() ?? $part->getContentId()));
            }
        }

        if (count($parts) > 1) {
            throw new TransportException('email_to_user() carries at most one attachment.');
        }

        if ($parts === []) {
            return ['', '', false];
        }

        $part = $parts[0];
        $temporary = $this->isData($part);
        $path = $temporary ? $this->dataFile($part) : $this->filePath($part);
        $name = $part->getFilename();

        // The name the message gave, without a directory part.
        return [$path, $name !== null && basename($name) !== '' ? basename($name) : basename($path), $temporary];
    }

    /**
     * An attachment given as data, which Symfony Mailer accepts and
     * email_to_user() cannot take: written to a file of a new directory of
     * Moodle's request directory (`$CFG->localrequestdir`), attached from
     * there and removed after the send. The file name keeps only
     * `[A-Za-z0-9._-]` of the given name, with no run of dots, which
     * email_to_user() would read as a `..` in the path and replace the
     * attachment with an error text, and no leading dot.
     */
    private function dataFile(DataPart $part): string
    {
        // Moodle throws when it cannot make the directory.
        $directory = make_request_directory();

        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($part->getFilename() ?? '')) ?? '';
        $name = ltrim(preg_replace('/\.{2,}/', '.', $name) ?? '', '.');

        $path = $directory . '/' . ($name !== '' ? $name : 'attachment');

        if (file_put_contents($path, $part->getBody()) === false) {
            throw new TransportException('The attachment could not be written to the request directory.');
        }

        return $path;
    }

    /**
     * The path of a file-backed attachment, after the checks that keep it
     * inside `$CFG->dataroot` or `$CFG->tempdir`.
     */
    private function isData(DataPart $part): bool
    {
        return !$this->body($part) instanceof File;
    }

    /**
     * The body of a part: the File that backs it, or its data.
     */
    private function body(DataPart $part): mixed
    {
        // The body of a TextPart is private; its serialized form carries the File that backs it.
        $data = $part->__serialize();

        return $data['_parent']['body'] ?? $data['body'] ?? null;
    }

    private function filePath(DataPart $part): string
    {
        $body = $this->body($part);
        \assert($body instanceof File);

        $path = $body->getPath();

        if (str_contains($path, '..')) {
            throw new TransportException(sprintf('The attachment path "%s" contains "..".', $path));
        }

        $directories = $this->allowedDirectories();

        if (!$this->isUnder($path, $directories)) {
            throw new TransportException(sprintf('The attachment "%s" is outside the Moodle data and temp directories.', $path));
        }

        // A link that leaves the allowed directories is as outside as a path that does.
        $real = realpath($path);

        if ($real === false || !is_file($real) || !is_readable($real)) {
            // email_to_user() would drop the attachment without an error and still report a delivery.
            throw new TransportException(sprintf('The attachment "%s" is not a readable file.', $path));
        }

        if (!$this->isUnder($real, array_map(static fn (string $directory): string => realpath($directory) ?: $directory, $directories))) {
            throw new TransportException(sprintf('The attachment "%s" resolves outside the Moodle data and temp directories.', $path));
        }

        return $path;
    }

    /**
     * @return list<string>
     */
    private function allowedDirectories(): array
    {
        global $CFG;

        $directories = [];

        foreach (['dataroot', 'tempdir'] as $name) {
            $value = $CFG->{$name} ?? '';

            if (is_string($value) && $value !== '') {
                $directories[] = $value;
            }
        }

        return $directories;
    }

    /**
     * @param list<string> $directories
     */
    private function isUnder(string $path, array $directories): bool
    {
        $path = str_replace('\\', '/', $path);

        foreach ($directories as $directory) {
            if (str_starts_with($path, rtrim(str_replace('\\', '/', $directory), '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * A deliverable pseudo-user for an arbitrary address, cloned from the
     * no-reply user so every field Moodle's mail pipeline reads is present.
     *
     * The no-reply user may be a real account (`$CFG->noreplyuserid`), often
     * with auth `nologin` or suspended; email_to_user() sends nothing to such a
     * user and still returns true. The fields it checks are therefore fixed,
     * and the id is Moodle's non-account no-reply id, so no real account's
     * bounce counts or preferences apply to the recipient.
     */
    private function pseudoUser(Address $address): stdClass
    {
        // (object)(array) copy: the moodle-stubs signature declares a namespace-relative stdClass return.
        $user = (object) (array) core_user::get_noreply_user();
        $user->email = $address->getAddress();
        $user->firstname = $address->getName() !== '' ? $address->getName() : $address->getAddress();
        $user->lastname = '';
        $user->mailformat = 1;
        $user->emailstop = 0;
        $user->id = core_user::NOREPLY_USER;
        $user->auth = 'manual';
        $user->suspended = 0;
        $user->deleted = 0;

        return $user;
    }

    /**
     * @param null|resource|string $body
     */
    private function text(mixed $body): ?string
    {
        if (is_resource($body)) {
            rewind($body);

            return (string) stream_get_contents($body);
        }

        return is_string($body) ? $body : null;
    }
}
