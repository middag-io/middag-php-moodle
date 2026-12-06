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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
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
        $this->sink('DELETE', '/api/v1/messages');
    }

    protected function createTransport(): TransportInterface
    {
        return new MoodleMailTransport();
    }

    protected function delivered(): array
    {
        $messages = json_decode($this->sink('GET', '/api/v1/messages'), true);

        return array_map(static fn ($message): object => (object) $message, (array) ($messages['messages'] ?? []));
    }

    protected function acceptedRecipients(): array
    {
        return ['jane@example.org'];
    }

    private function sink(string $method, string $path): string
    {
        $base = getenv('MIDDAG_MAIL_SINK');

        if (!is_string($base) || $base === '') {
            throw new RuntimeException('MIDDAG_MAIL_SINK must name the HTTP API of the mail sink.');
        }

        $curl = curl_init(rtrim($base, '/') . $path);
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        $body = curl_exec($curl);

        if (!is_string($body) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) >= 300) {
            throw new RuntimeException(sprintf('The mail sink answered %s %s with %d.', $method, $path, curl_getinfo($curl, CURLINFO_RESPONSE_CODE)));
        }

        return $body;
    }
}
