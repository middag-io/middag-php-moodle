<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Host;

use LogicException;

/** A browser over the web server of the site, with its cookies. */
final class Browser
{
    public const string ORIGIN = 'http://127.0.0.1';

    /** @var array<string, string> */
    public array $cookies = [];

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, list<string>>, body: string}
     */
    public function send(string $method, string $target, array $headers = [], string $body = ''): array
    {
        $answered = [];
        $headers += $this->cookies === [] ? [] : ['Cookie' => implode('; ', array_map(static fn (string $name, string $value): string => $name . '=' . rawurlencode($value), array_keys($this->cookies), $this->cookies))];
        $curl = curl_init(self::ORIGIN . $target);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PATH_AS_IS => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => array_map(static fn (string $name, string $value): string => "{$name}: {$value}", array_keys($headers), array_values($headers)),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$answered): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $answered[strtolower($name)][] = trim($value);
                }

                return strlen($line);
            },
        ] + ($body === '' ? [] : [CURLOPT_POSTFIELDS => $body]));
        $content = curl_exec($curl);

        if (!is_string($content)) {
            throw new LogicException(curl_error($curl));
        }

        foreach ($answered['set-cookie'] ?? [] as $line) {
            [$name, $value] = explode('=', explode(';', $line, 2)[0], 2);
            $this->cookies[$name] = rawurldecode($value);
        }

        return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => $answered, 'body' => $content];
    }

    /** By the page of Moodle. The address to which it sends the person, or null when it did not accept. */
    public function signIn(string $name, string $password): ?string
    {
        $page = $this->send('GET', '/login/index.php');

        if (preg_match('/name="logintoken" value="([^"]+)"/', $page['body'], $match) !== 1) {
            throw new LogicException('The page of the sign-in has no form: ' . $page['status']);
        }
        $answer = $this->send('POST', '/login/index.php', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['logintoken' => $match[1], 'username' => $name, 'password' => $password], arg_separator: '&'));
        $to = $answer['headers']['location'][0] ?? null;

        // Moodle first tests that the browser kept the session. Who was refused goes back to the form.
        return $to === null || !str_contains($to, 'testsession=') ? null : $this->send('GET', substr($to, strlen(self::ORIGIN)))['headers']['location'][0] ?? null;
    }
}
