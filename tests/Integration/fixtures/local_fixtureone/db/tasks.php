<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_fixtureone\task\recurring_task;
use Middag\Moodle\Bus\ScheduledTaskProjection;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

// The projected scheduled task: the row is read from the command's attribute,
// with no container and no kernel.

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

require_once __DIR__ . '/../lib.php';

$tasks = [
    ScheduledTaskProjection::row(recurring_task::class),
];
