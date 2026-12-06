<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Fixture;

use Middag\Framework\Http\Contract\ResponseEmitterInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An emitter that records the emission in {@see EntryController::$seen}
 * and, when asked, fails after part of the response went out.
 *
 * @internal
 */
final class RecordingEmitter implements ResponseEmitterInterface
{
    public static bool $fail = false;

    public function emit(Response $response): void
    {
        EntryController::$seen[] = 'emit';

        if (self::$fail) {
            throw new RuntimeException('the stream failed halfway');
        }
    }
}
