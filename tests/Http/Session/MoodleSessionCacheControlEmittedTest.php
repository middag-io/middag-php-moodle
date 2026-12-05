<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Http\Session;

use Middag\Moodle\Http\MoodleResponseEmitter;
use Middag\Moodle\Tests\Http\Fixture\HeaderRecorder;
use Middag\Moodle\Tests\Http\Session\Fixture\SessionEntryTestCase;
use Middag\Moodle\Tests\Runtime\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;

/**
 * The rule holds on what leaves PHP: after the emitter, exactly one
 * `Cache-Control` header carries private, must-revalidate and max-age=0, in
 * place of the value Moodle's `send_headers()` queued; a `no-store` Moodle
 * queued stays in the value.
 *
 * @internal
 */
#[CoversClass(MoodleResponseEmitter::class)]
#[RunTestsInSeparateProcesses]
final class MoodleSessionCacheControlEmittedTest extends SessionEntryTestCase
{
    #[Test]
    public function oneCacheControlHeaderReplacesTheOneMoodleQueued(): void
    {
        $response = $this->serveMain('/write');
        $recorder = HeaderRecorder::start(['Cache-Control: private, pre-check=0, post-check=0, max-age=0']);

        $this->emit($response);

        $values = $recorder->values('Cache-Control');
        self::assertCount(1, $values);
        self::assertSame(['max-age=0', 'must-revalidate', 'private'], $this->directives($values[0]));
    }

    #[Test]
    public function aNoStoreMoodleQueuedStays(): void
    {
        // A child web process queues no-store (maintenance response).
        $response = $this->serveMain('/write');
        $recorder = HeaderRecorder::start(['Cache-Control: no-store']);

        $this->emit($response);

        $values = $recorder->values('Cache-Control');
        self::assertCount(1, $values);
        self::assertSame(['max-age=0', 'must-revalidate', 'no-store', 'private'], $this->directives($values[0]));
    }

    private function emit(Response $response): void
    {
        ob_start();
        (new MoodleResponseEmitter(new RecordingLogger()))->emit($response);
        ob_end_clean();
    }

    /**
     * @return list<string>
     */
    private function directives(string $value): array
    {
        $directives = array_map('trim', explode(',', $value));
        sort($directives);

        return $directives;
    }
}
