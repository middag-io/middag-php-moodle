<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Integration\Fixture;

use RuntimeException;

/**
 * A browser for the site the integration job serves (php-fpm behind nginx at
 * `$CFG->wwwroot`): real HTTP requests with a cookie jar, so one Moodle
 * session spans several requests. Redirects are not followed.
 */
final readonly class SiteBrowser
{
    private string $cookieJar;

    public function __construct(private string $wwwroot)
    {
        $jar = tempnam(sys_get_temp_dir(), 'it-cookies-');

        if ($jar === false) {
            throw new RuntimeException('No cookie jar could be created.');
        }

        $this->cookieJar = $jar;
    }

    public function __destruct()
    {
        if (is_file($this->cookieJar)) {
            unlink($this->cookieJar);
        }
    }

    public static function forSite(): self
    {
        global $CFG;

        return new self(rtrim((string) $CFG->wwwroot, '/'));
    }

    /**
     * Log in through Moodle's own login form.
     */
    public function login(string $username, string $password): void
    {
        $form = $this->get('/login/index.php');

        if (preg_match('/name="logintoken" value="([^"]+)"/', $form->body, $match) !== 1) {
            throw new RuntimeException('The login form has no login token.');
        }

        $answer = $this->post('/login/index.php', ['username' => $username, 'password' => $password, 'logintoken' => $match[1]]);

        // A refused login answers the form again or sends back to it; an
        // accepted one sets the session, whatever the redirect Moodle chose.
        // The proof: a page that needs a login answers without a redirect.
        $hops = [$answer->status . ' ' . ($answer->header('location') ?? '')];

        // Follow Moodle's own redirects (the session cookie test among them).
        for ($hop = 0; $hop < 5 && in_array($answer->status, [302, 303], true); ++$hop) {
            $location = (string) $answer->header('location');
            $answer = $this->get(str_starts_with($location, $this->wwwroot) ? substr($location, strlen($this->wwwroot)) : $location);
            $hops[] = $answer->status . ' ' . ($answer->header('location') ?? '');
        }

        $profile = $this->get('/user/profile.php');

        if ($profile->status !== 200) {
            $error = preg_match('/id="loginerrormessage"[^>]*>(.*?)</s', $answer->body, $found) === 1
                ? trim(strip_tags($found[1]))
                : substr(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('#<(script|style|head)\b.*?</\1>#s', '', $answer->body)))), 0, 600);

            throw new RuntimeException(sprintf('The login of %s was refused: %s (%s; cookie on the form: %s); then %d %s on the profile page.', $username, implode(' -> ', $hops), $error, $form->header('set-cookie') ?? 'none', $profile->status, $profile->header('location') ?? ''));
        }
    }

    /**
     * @param array<string, string> $headers
     */
    public function get(string $path, array $headers = []): HttpAnswer
    {
        return $this->send('GET', $path, null, $headers);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    public function post(string $path, array $fields, array $headers = []): HttpAnswer
    {
        return $this->send('POST', $path, http_build_query($fields, '', '&'), $headers + ['Content-Type' => 'application/x-www-form-urlencoded']);
    }

    /**
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, ?string $body = null, array $headers = []): HttpAnswer
    {
        $curl = curl_init($this->wwwroot . $path);
        $responseHeaders = [];
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => 60,
            // A browser user agent: Moodle treats a request without one as a
            // client whose session it may not keep.
            CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) middag-integration',
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);

                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);

        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $content = curl_exec($curl);

        if (!is_string($content)) {
            throw new RuntimeException(sprintf('%s %s failed: %s', $method, $path, curl_error($curl)));
        }

        return new HttpAnswer((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders, $content);
    }
}
