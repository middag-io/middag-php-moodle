<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http;

use LogicException;
use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The host emitter: the first value of a header replaces what Moodle queued,
 * later values and `Set-Cookie` append, Moodle's protective headers are never
 * weakened, and with headers already sent only the body goes out.
 *
 * @internal
 */
#[CoversClass(MoodleResponseEmitter::class)]
final class MoodleResponseEmitterTest extends TestCase
{
    protected function tearDown(): void
    {
        HeaderRecorder::stop();
        RecordingLogger::$records = [];
    }

    #[Test]
    public function implementsTheFrameworkInterfaceOnly(): void
    {
        $reflection = new ReflectionClass(MoodleResponseEmitter::class);

        self::assertSame([ResponseEmitterInterface::class], $reflection->getInterfaceNames());
        self::assertTrue($reflection->isFinal());
        self::assertStringContainsString('@api', (string) $reflection->getDocComment());
        self::assertNull($reflection->getParentClass() ?: null);
        self::assertSame(['__construct', 'emit'], array_map(static fn (ReflectionMethod $method): string => $method->getName(), $reflection->getMethods(ReflectionMethod::IS_PUBLIC)));
    }

    #[Test]
    public function firstValueReplacesAndSubsequentValuesAppend(): void
    {
        $recorder = HeaderRecorder::start(['Content-Type: text/html; charset=utf-8', 'X-Multi: stale']);
        $response = new Response('body', 418);
        $response->headers->set('X-Multi', ['one', 'two']);
        $response->headers->set('Content-Type', 'application/json');

        $this->emit($response);

        self::assertSame(['one', 'two'], $recorder->values('X-Multi'));
        self::assertSame(['application/json'], $recorder->values('Content-Type'));
        self::assertContains('replace X-Multi: one', $recorder->calls);
        self::assertContains('append X-Multi: two', $recorder->calls);
        self::assertSame(418, $recorder->status);
    }

    #[Test]
    public function unrelatedMoodleHeadersStay(): void
    {
        $recorder = HeaderRecorder::start(['Pragma: no-cache', 'Expires: Mon, 20 Dec 1998 01:00:00 GMT', 'Accept-Ranges: none']);

        $this->emit(new Response('body'));

        self::assertSame(['no-cache'], $recorder->values('Pragma'));
        self::assertSame(['Mon, 20 Dec 1998 01:00:00 GMT'], $recorder->values('Expires'));
        self::assertSame(['none'], $recorder->values('Accept-Ranges'));
    }

    #[Test]
    public function setCookieAppendsAndNeverReplaces(): void
    {
        $recorder = HeaderRecorder::start(['Set-Cookie: MoodleSession=abc; path=/; HttpOnly']);
        $response = new Response('body');
        $response->headers->setCookie(Cookie::create('first', '1'));
        $response->headers->setCookie(Cookie::create('second', '2'));

        $this->emit($response);

        $cookies = $recorder->values('Set-Cookie');
        self::assertCount(3, $cookies);
        self::assertStringStartsWith('MoodleSession=abc', $cookies[0]);
        self::assertStringStartsWith('first=1', $cookies[1]);
        self::assertStringStartsWith('second=2', $cookies[2]);

        foreach ($recorder->calls as $call) {
            if (str_contains($call, 'Set-Cookie')) {
                self::assertStringStartsWith('append ', $call);
            }
        }
    }

    #[Test]
    public function oneCacheControlReachesTheClient(): void
    {
        $recorder = HeaderRecorder::start(['Cache-Control: max-age=600, public']);
        $response = new Response('body');
        $response->headers->set('Cache-Control', 'private, max-age=0');

        $this->emit($response);

        self::assertSame(['max-age=0, private'], $recorder->values('Cache-Control'));
    }

    #[Test]
    public function noStoreQueuedByMoodleIsKept(): void
    {
        $recorder = HeaderRecorder::start(['Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0']);
        $response = new Response('body');
        $response->headers->set('Cache-Control', 'private, max-age=0');

        $this->emit($response);

        $values = $recorder->values('Cache-Control');
        self::assertCount(1, $values);
        self::assertStringContainsString('no-store', $values[0]);
        self::assertStringContainsString('private', $values[0]);
        self::assertSame(1, substr_count($values[0], 'no-store'));

        // A response that already carries it is left as it is.
        $recorder = HeaderRecorder::start(['Cache-Control: no-store']);
        $again = new Response('body');
        $again->headers->set('Cache-Control', 'no-store, private');
        $this->emit($again);

        self::assertSame(['no-store, private'], $recorder->values('Cache-Control'));
    }

    #[Test]
    public function securityHeadersOfTheSiteAreNotReplaced(): void
    {
        $recorder = HeaderRecorder::start([
            'X-Frame-Options: sameorigin',
            'X-Content-Type-Options: nosniff',
            'Referrer-Policy: strict-origin-when-cross-origin',
            "Content-Security-Policy: default-src 'self'",
        ]);
        $response = new Response('body');
        $response->headers->set('X-Frame-Options', 'ALLOWALL');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', 'default-src *');
        $response->headers->set('Permissions-Policy', 'camera=()');

        $this->emit($response);

        self::assertSame(['sameorigin'], $recorder->values('X-Frame-Options'));
        self::assertSame(['nosniff'], $recorder->values('X-Content-Type-Options'));
        self::assertSame(['strict-origin-when-cross-origin'], $recorder->values('Referrer-Policy'));
        self::assertSame(["default-src 'self'"], $recorder->values('Content-Security-Policy'));
        self::assertSame(['camera=()'], $recorder->values('Permissions-Policy'), 'A header Moodle did not queue goes out.');

        $warned = array_map(static fn (array $record): mixed => $record['context']['header'] ?? null, array_filter(
            RecordingLogger::$records,
            static fn (array $record): bool => $record['level'] === 'warning',
        ));
        self::assertEqualsCanonicalizing(['X-Frame-Options', 'Content-Security-Policy'], array_values($warned));
    }

    #[Test]
    public function aSecurityHeaderThatMoodleDidNotQueueIsSentFromTheResponse(): void
    {
        $recorder = HeaderRecorder::start([]);
        $response = new Response('body');
        $response->headers->set('X-Frame-Options', 'DENY');

        $this->emit($response);

        self::assertSame(['DENY'], $recorder->values('X-Frame-Options'));
        self::assertSame([], RecordingLogger::$records);
    }

    #[Test]
    public function headersAlreadySentSkipsHeadersAndKeepsTheBody(): void
    {
        $recorder = HeaderRecorder::start(['Content-Type: text/html'], ['/var/www/moodle/earlier.php', 12]);
        $response = new Response('late body', 201);
        $response->headers->set('X-Late', 'yes');
        $response->headers->setCookie(Cookie::create('late', '1'));

        $body = $this->emit($response);

        self::assertSame('late body', $body);
        self::assertSame([], $recorder->calls);
        self::assertNull($recorder->status);
        self::assertSame(['Content-Type: text/html'], $recorder->lines);
    }

    #[Test]
    public function headersAlreadySentLogsOneWarning(): void
    {
        HeaderRecorder::start([], ['/var/www/moodle/earlier.php', 12]);

        $this->emit(new Response('body'));

        self::assertCount(1, RecordingLogger::$records);
        self::assertSame('warning', RecordingLogger::$records[0]['level']);
        self::assertSame('/var/www/moodle/earlier.php', RecordingLogger::$records[0]['context']['file']);
        self::assertSame(12, RecordingLogger::$records[0]['context']['line']);
    }

    #[Test]
    public function neverEndsTheRequest(): void
    {
        HeaderRecorder::start();
        $response = new class('body') extends Response {
            public function send(bool $flush = true): static
            {
                throw new LogicException('The emitter must not call send().');
            }
        };

        $this->emit($response);

        $source = (string) file_get_contents((string) (new ReflectionClass(MoodleResponseEmitter::class))->getFileName());
        $calls = [];

        foreach (PhpToken::tokenize($source) as $token) {
            if ($token->is([T_STRING, T_EXIT])) {
                $calls[] = strtolower($token->text);
            }
        }

        foreach (['send', 'fastcgi_finish_request', 'litespeed_finish_request', 'flush', 'exit', 'die', 'ob_start', 'ob_end_clean', 'ob_end_flush', 'ob_flush'] as $forbidden) {
            self::assertNotContains($forbidden, $calls, $forbidden);
        }
    }

    /**
     * @return string the body the emitter sent
     */
    private function emit(Response $response): string
    {
        ob_start();
        (new MoodleResponseEmitter(new RecordingLogger()))->emit($response);

        return (string) ob_get_clean();
    }
}
