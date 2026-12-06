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
use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The body goes through `sendContent()`: a `StreamedResponse` and a
 * `BinaryFileResponse` stream, the response is never cast to a string, and the
 * emitter leaves the output buffers as they were.
 *
 * @internal
 */
#[CoversClass(MoodleResponseEmitter::class)]
final class StreamedResponseEmissionTest extends TestCase
{
    protected function setUp(): void
    {
        HeaderRecorder::start();
    }

    protected function tearDown(): void
    {
        HeaderRecorder::stop();
    }

    #[Test]
    public function aStreamedResponseStreamsThroughSendContent(): void
    {
        $chunks = [];
        $response = new StreamedResponse(static function () use (&$chunks): void {
            foreach (['alpha', 'beta', 'gamma'] as $chunk) {
                echo $chunk;
                $chunks[] = $chunk;
            }
        });

        $body = $this->emitted($response);

        self::assertSame('alphabetagamma', $body);
        self::assertSame(['alpha', 'beta', 'gamma'], $chunks);
    }

    #[Test]
    public function aBinaryFileResponseStreamsItsFile(): void
    {
        $response = new BinaryFileResponse(__FILE__);

        self::assertSame((string) file_get_contents(__FILE__), $this->emitted($response));
    }

    #[Test]
    public function theResponseIsNeverCastToAString(): void
    {
        $response = new class('plain body') extends Response {
            public function __toString(): string
            {
                throw new LogicException('The emitter must not cast the response to a string.');
            }
        };

        self::assertSame('plain body', $this->emitted($response));
    }

    #[Test]
    public function outputBuffersAreUntouched(): void
    {
        $level = ob_get_level();
        ob_start();
        echo 'before|';
        $inside = ob_get_level();

        (new MoodleResponseEmitter(new ErrorLogLogger()))->emit(new StreamedResponse(static function (): void {
            echo 'streamed';
        }));

        self::assertSame($inside, ob_get_level(), 'The emitter opened or closed no buffer.');
        self::assertSame('before|streamed', ob_get_clean());
        self::assertSame($level, ob_get_level());
    }

    private function emitted(Response $response): string
    {
        ob_start();
        (new MoodleResponseEmitter(new ErrorLogLogger()))->emit($response);

        return (string) ob_get_clean();
    }
}
