<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Client;

use core_useragent;
use InvalidArgumentException;
use JsonException;
use Middag\Moodle\Shared\Util\Debug;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * HTTP client adapter using Symfony HttpClient via PSR-18 bridge.
 *
 * Preserves the previous Guzzle-based API surface: get/post/put/patch/delete
 * return PSR-7 ResponseInterface on success, decoded JSON on error with
 * parseable body, or null on connection/parse failure.
 *
 * Consumers compose this class: wrap it or inject it into their own client.
 * It is final and not meant to be extended.
 *
 * @api
 */
final class HttpClientAdapter
{
    private Psr18Client $psrClient;

    /** @var array<string, string> */
    private array $defaultHeaders;

    public function __construct(private readonly string $baseUri = '')
    {
        global $CFG;

        $config = [
            'timeout' => 30,
            'verify_peer' => true,
            'verify_host' => true,
        ];

        if (!empty($CFG->proxyhost)) {
            $proxy = $CFG->proxyhost;
            if (!empty($CFG->proxyport)) {
                $proxy .= ':' . $CFG->proxyport;
            }

            if (!empty($CFG->proxyuser) && !empty($CFG->proxypassword)) {
                $proxy = $CFG->proxyuser . ':' . $CFG->proxypassword . '@' . $proxy;
            }

            $config['proxy'] = $proxy;
        }

        /** @var HttpClientInterface $symfony */
        $symfony = HttpClient::create($config);
        $factory = new Psr17Factory();
        $this->psrClient = new Psr18Client($symfony, $factory, $factory);

        $this->defaultHeaders = [
            'User-Agent' => core_useragent::get_moodlebot_useragent(),
            'Accept' => 'application/json',
        ];
    }

    public function setHeader(string $key, string $value): self
    {
        $this->defaultHeaders[$key] = $value;

        return $this;
    }

    public function setAuthorizationBearer(string $token): self
    {
        return $this->setHeader('Authorization', 'Bearer ' . $token);
    }

    public function setContentType(string $contentType): self
    {
        return $this->setHeader('Content-Type', $contentType);
    }

    /**
     * Overrides the total request timeout (seconds), replacing the 30s default.
     * Use for slow upstreams (e.g. TTS synthesis).
     */
    public function setTimeout(int $seconds): self
    {
        $this->psrClient = $this->psrClient->withOptions(['timeout' => $seconds]);

        return $this;
    }

    public function get(string $uri, array $query = []): mixed
    {
        $target = $this->buildUri($uri, $query);

        return $this->request('GET', $target, null, null);
    }

    public function post(string $uri, array $data = [], bool $asJson = true): mixed
    {
        if ($asJson) {
            $body = json_encode($data, JSON_THROW_ON_ERROR);
            $contentType = 'application/json';
        } else {
            $body = http_build_query($data);
            $contentType = 'application/x-www-form-urlencoded';
        }

        return $this->request('POST', $this->buildUri($uri), $body, $contentType);
    }

    /**
     * Sends a multipart/form-data POST. Each entry of $data is an array with
     * `name` and `contents`, plus optional `filename` and `headers`; other
     * entries are skipped.
     *
     * @param array<int|string, mixed> $data
     *
     * @throws InvalidArgumentException when a part name, filename or part header
     *                                  holds CR, LF or NUL, or a part header name
     *                                  is not a token; nothing is sent and no
     *                                  stream in $data is read or closed
     */
    public function postMultipart(string $uri, array $data = []): mixed
    {
        $boundary = '----MIDDAG' . bin2hex(random_bytes(8));
        $body = $this->buildMultipart($data, $boundary);

        return $this->request('POST', $this->buildUri($uri), $body, 'multipart/form-data; boundary=' . $boundary);
    }

    public function put(string $uri, array $data = []): mixed
    {
        return $this->request('PUT', $this->buildUri($uri), json_encode($data, JSON_THROW_ON_ERROR), 'application/json');
    }

    public function patch(string $uri, array $data = []): mixed
    {
        return $this->request('PATCH', $this->buildUri($uri), json_encode($data, JSON_THROW_ON_ERROR), 'application/json');
    }

    public function delete(string $uri, array $query = []): mixed
    {
        return $this->request('DELETE', $this->buildUri($uri, $query), null, null);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUri(string $uri, array $query = []): string
    {
        $full = $this->baseUri !== '' && !str_starts_with($uri, 'http') ? rtrim($this->baseUri, '/') . '/' . ltrim($uri, '/') : $uri;

        if ($query !== []) {
            $separator = str_contains($full, '?') ? '&' : '?';
            $full .= $separator . http_build_query($query);
        }

        return $full;
    }

    /**
     * Builds a multipart/form-data body (RFC 7578).
     *
     * The part name and filename are written as quoted-strings: a backslash or
     * a double quote in them is escaped with a backslash. A CR, LF or NUL in a
     * name, filename, part header name or part header value is refused, so a
     * caller-supplied value cannot end the header line and inject a header or
     * a part. A part header name must also be an RFC 9110 token.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException when a name, filename or part header is unsafe
     */
    private function buildMultipart(array $data, string $boundary): string
    {
        // First pass: validate and render every part header, so a refused
        // value throws before any caller stream is read or closed.
        $parts = [];
        foreach ($data as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (!isset($field['name'], $field['contents'])) {
                continue;
            }

            $headerLines = 'Content-Disposition: form-data; name="' . $this->multipartParameter($field['name'], 'name') . '"';

            if (isset($field['filename'])) {
                $headerLines .= '; filename="' . $this->multipartParameter($field['filename'], 'filename') . '"';
            }

            $headerLines .= "\r\n";

            if (isset($field['headers']) && is_array($field['headers'])) {
                foreach ($field['headers'] as $h => $v) {
                    $headerLines .= $this->multipartHeader($h, $v);
                }
            }

            $parts[] = [$headerLines, $field['contents']];
        }

        $body = '';
        foreach ($parts as [$headerLines, $contents]) {
            if (is_resource($contents)) {
                $stream = $contents;
                $contents = stream_get_contents($stream);
                fclose($stream);
            }

            $body .= "--{$boundary}\r\n" . $headerLines . "\r\n" . $contents . "\r\n";
        }

        return $body . "--{$boundary}--\r\n";
    }

    /**
     * Returns a Content-Disposition parameter value ready to sit between double
     * quotes: refuses CR, LF and NUL, escapes backslash and double quote.
     */
    private function multipartParameter(mixed $value, string $label): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('Multipart part %s must be a scalar value.', $label));
        }

        $value = (string) $value;
        $this->assertNoLineBreak($value, sprintf('Multipart part %s', $label));

        return addcslashes($value, '"\\');
    }

    /**
     * Returns one part header line. The name must be an RFC 9110 token and the
     * value must not hold CR, LF or NUL.
     */
    private function multipartHeader(int|string $name, mixed $value): string
    {
        $name = (string) $name;
        if (preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/D', $name) !== 1) {
            throw new InvalidArgumentException('Multipart part header name must be an RFC 9110 token.');
        }

        if (!is_scalar($value)) {
            throw new InvalidArgumentException(sprintf('Multipart part header "%s" value must be a scalar value.', $name));
        }

        $value = (string) $value;
        $this->assertNoLineBreak($value, sprintf('Multipart part header "%s" value', $name));

        return "{$name}: {$value}\r\n";
    }

    private function assertNoLineBreak(string $value, string $label): void
    {
        if (strpbrk($value, "\r\n\0") !== false) {
            throw new InvalidArgumentException($label . ' must not contain CR, LF or NUL.');
        }
    }

    private function request(string $method, string $uri, ?string $body, ?string $contentType): mixed
    {
        $request = $this->psrClient->createRequest($method, $uri);

        foreach ($this->defaultHeaders as $h => $v) {
            $request = $request->withHeader($h, $v);
        }

        if ($contentType !== null) {
            $request = $request->withHeader('Content-Type', $contentType);
        }

        if ($body !== null) {
            $request = $request->withBody($this->psrClient->createStream($body));
        }

        try {
            $response = $this->psrClient->sendRequest($request);

            if ($response->getStatusCode() >= 400) {
                return $this->decodeOrResponse($response, $method, $uri);
            }

            return $response;
        } catch (ClientExceptionInterface $clientException) {
            Debug::trace(sprintf('HTTP Connection Error %s %s: ', $method, $uri) . $clientException->getMessage());

            return null;
        }
    }

    private function decodeOrResponse(ResponseInterface $response, string $method, string $uri): mixed
    {
        $content = (string) $response->getBody();

        try {
            return json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            Debug::trace(sprintf('HTTP Error %s %s: HTTP %d', $method, $uri, $response->getStatusCode()));

            return $response;
        }
    }
}
