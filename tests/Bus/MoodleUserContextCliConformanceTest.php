<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Bus;

use Middag\Moodle\Bus\MoodleUserContext;
use Middag\Moodle\Tests\Bus\Fixture\MoodleUserContextConformanceCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The user context kit, with a CLI script as the system work: in a process that defines `CLI_SCRIPT`, the resolver names no user, outside a task too. Each test runs in its own process, so the constant is defined there only.
 *
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoodleUserContextCliConformanceTest extends MoodleUserContextConformanceCase
{
    protected function actAsSystemWork(): void
    {
        if (!\defined('CLI_SCRIPT')) {
            \define('CLI_SCRIPT', true);
        }
    }
}
