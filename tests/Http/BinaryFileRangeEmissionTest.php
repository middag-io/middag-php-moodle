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

use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Logging\ErrorLogLogger;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * A ranged file download is answered `206` with `Accept-Ranges: bytes`: the
 * response's value replaces the `Accept-Ranges: none` that Moodle queued.
 *
 * @internal
 */
#[CoversClass(MoodleResponseEmitter::class)]
final class BinaryFileRangeEmissionTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'mfmrange');
        file_put_contents($this->file, 'abcdefghij');
    }

    protected function tearDown(): void
    {
        HeaderRecorder::stop();
        @unlink($this->file);
    }

    #[Test]
    public function aRangedDownloadIsAnswered206WithAcceptRangesBytes(): void
    {
        $recorder = HeaderRecorder::start(['Accept-Ranges: none', 'Cache-Control: public, max-age=60']);
        $request = Request::create('/file');
        $request->headers->set('Range', 'bytes=2-5');

        $response = new BinaryFileResponse($this->file);
        $response->prepare($request);

        ob_start();
        (new MoodleResponseEmitter(new ErrorLogLogger()))->emit($response);
        $body = ob_get_clean();

        self::assertSame(206, $recorder->status);
        self::assertSame(['bytes'], $recorder->values('Accept-Ranges'));
        self::assertSame(['bytes 2-5/10'], $recorder->values('Content-Range'));
        self::assertCount(1, $recorder->values('Cache-Control'));
        self::assertSame('cdef', $body);
    }

    #[Test]
    public function aWholeDownloadStillAnnouncesBytes(): void
    {
        $recorder = HeaderRecorder::start(['Accept-Ranges: none']);
        $response = new BinaryFileResponse($this->file);
        $response->prepare(Request::create('/file'));

        ob_start();
        (new MoodleResponseEmitter(new ErrorLogLogger()))->emit($response);
        $body = ob_get_clean();

        self::assertSame(200, $recorder->status);
        self::assertSame(['bytes'], $recorder->values('Accept-Ranges'));
        self::assertSame('abcdefghij', $body);
    }
}
