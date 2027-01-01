<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_cases\task\local;
use local_cases\task\local_early;
use local_cases\task\nightly;
use local_cases\task\quarter;
use Middag\Moodle\Bus\ScheduledTaskProjection;

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

require_once __DIR__ . '/../lib.php';

$tasks = array_map(static fn (string $task): array => ScheduledTaskProjection::row($task, disabled: true), [nightly::class, quarter::class, local::class, local_early::class]);
