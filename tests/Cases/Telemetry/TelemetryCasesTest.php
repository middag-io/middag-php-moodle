<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Telemetry;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class TelemetryCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'telemetry';
    }

    protected static function paths(): array
    {
        return [TelemetryAdapter::APPLICATION, TelemetryAdapter::CHANNEL];
    }

    protected static function known(): array
    {
        return self::ofTheFramework('t04') + [
            't05' => new Known(Outcome::Missing, 'Only the start of an application with no host marks a new version. In Moodle nothing writes it. The lines have the new one.', [1 => ['marked'], 4 => ['marked']]),
        ];
    }

    protected function adapter(array $suite, array $case, string $path): TelemetryAdapter
    {
        return new TelemetryAdapter($suite, $path, $this->project);
    }
}
