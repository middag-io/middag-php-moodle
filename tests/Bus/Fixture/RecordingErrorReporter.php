<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus\Fixture;

use Middag\Framework\Observability\Contract\ErrorReporterInterface;
use Throwable;

/** A tool of errors that keeps what it receives. */
final class RecordingErrorReporter implements ErrorReporterInterface
{
    /** @var list<array{Throwable, array<string, mixed>}> */
    public static array $reports = [];

    public function report(Throwable $throwable, array $context = []): void
    {
        self::$reports[] = [$throwable, $context];
    }
}
