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

/**
 * The user context kit, with an upgrade as the system work: the resolver names no user while `$CFG->upgraderunning` is set.
 *
 * @internal
 */
#[CoversClass(MoodleUserContext::class)]
final class MoodleUserContextUpgradeConformanceTest extends MoodleUserContextConformanceCase
{
    protected function actAsSystemWork(): void
    {
        $GLOBALS['CFG']->upgraderunning = time();
    }
}
