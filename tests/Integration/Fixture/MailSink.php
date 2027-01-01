<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use RuntimeException;

/**
 * The mail sink of the job: Mailpit, whose HTTP API MIDDAG_MAIL_SINK names.
 *
 * @internal
 */
final class MailSink
{
    public static function clear(): void
    {
        self::ask('DELETE');
    }

    /**
     * @return list<array{to: list<string>, subject: string}>
     */
    public static function messages(): array
    {
        $answer = json_decode(self::ask('GET'), true, flags: JSON_THROW_ON_ERROR);

        return array_map(static fn (array $message): array => ['to' => array_column($message['To'] ?? [], 'Address'), 'subject' => (string) ($message['Subject'] ?? '')], array_values($answer['messages'] ?? []));
    }

    public static function ask(string $method, string $path = '/api/v1/messages'): string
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
