<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Ports;

use Middag\Framework\Mail\Conformance\MailTransportConformanceTestCase;
use Middag\Moodle\Mail\MoodleMailTransport;
use Middag\Moodle\Tests\Integration\Fixture\MailSink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The framework's mail transport kit against Moodle's real email_to_user(),
 * which sends over SMTP to the mail sink of the job (Mailpit, whose HTTP API
 * MIDDAG_MAIL_SINK names). What reached the sink is what was delivered.
 *
 * @internal
 */
#[CoversClass(MoodleMailTransport::class)]
#[Group('mail-sink')]
final class MoodleMailTransportPortTest extends MailTransportConformanceTestCase
{
    protected function setUp(): void
    {
        MailSink::clear();
    }

    protected function createTransport(): TransportInterface
    {
        return new MoodleMailTransport();
    }

    protected function delivered(): array
    {
        $messages = json_decode(MailSink::ask('GET'), true);

        return array_map(static fn ($message): object => (object) $message, (array) ($messages['messages'] ?? []));
    }

    protected function acceptedRecipients(): array
    {
        return ['jane@example.org'];
    }
}
