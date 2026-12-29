<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Log;

use Middag\Framework\Tests\Cases\Known;
use Middag\Framework\Tests\Cases\Outcome;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class LogCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'log';
    }

    protected static function known(): array
    {
        return [
            'l24' => new Known(Outcome::Fails, 'A logger that the plugin binds is given as it is, so when its place is broken the failure reaches who writes.', [1 => ['broke']]),
            'l29' => new Known(Outcome::Fails, 'Every line ends with the trace of the request, and no field replaces it. A field with one of its names stays in the line too, beside the others.', [1 => ['fields']]),
        ] + self::ofTheFramework('l30');
    }

    protected function adapter(array $suite, array $case, string $path): LogAdapter
    {
        return new LogAdapter($suite, $this->project);
    }
}
