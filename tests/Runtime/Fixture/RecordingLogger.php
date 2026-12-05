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

use Psr\Log\AbstractLogger;
use Stringable;

/** A logger that keeps its records for the test to read. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public static array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        self::$records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
