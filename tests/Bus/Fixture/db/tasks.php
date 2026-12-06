<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Moodle\Bus\ScheduledTaskProjection;
use Middag\Moodle\Tests\Bus\Fixture\NightlyReportTask;
use Middag\Moodle\Tests\Bus\Fixture\PingTask;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The hand-written db/tasks.php of a plugin: it loads the autoloader, which is not a kernel,
// and projects each task class once.
if (!defined('MOODLE_INTERNAL')) {
    define('MOODLE_INTERNAL', true);
}

require_once __DIR__ . '/../../../../vendor/autoload.php';

$tasks = [
    ScheduledTaskProjection::row(PingTask::class),
    ScheduledTaskProjection::row(NightlyReportTask::class),
];
