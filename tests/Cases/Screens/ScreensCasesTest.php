<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Cases\Screens;

use Middag\Framework\Tests\Cases\Screens\ScreensAdapter;
use Middag\Moodle\Tests\Cases\Host\MoodleTestCase;

/** @internal */
final class ScreensCasesTest extends MoodleTestCase
{
    protected static function set(): string
    {
        return 'screens';
    }

    protected static function known(): array
    {
        return self::ofTheFramework('u03', 'u04', 'u05', 'u06', 'u10', 'u12', 'u13');
    }

    protected function adapter(array $suite, array $case, string $path): ScreensAdapter
    {
        return new ScreensAdapter($this->project);
    }
}
