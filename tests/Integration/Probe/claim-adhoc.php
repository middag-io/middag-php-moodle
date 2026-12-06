<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\task\adhoc_task;
use core\task\manager;

/*
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Run by AdhocRowLockTest in its own process: claims the next due adhoc task
 * of the class in argv[1] with the call Moodle's cron makes, prints
 * "claimed <id>", holds the claim until stdin closes, then completes it.
 */

define('CLI_SCRIPT', true);

// Never outlive the test that started it.
set_time_limit(60);

require getenv('MIDDAG_MOODLE_ROOT') . '/config.php';

$task = manager::get_next_adhoc_task(time(), false, (string) ($argv[1] ?? ''));

if (!$task instanceof adhoc_task) {
    echo "none\n";

    exit(1);
}

echo 'claimed ', $task->get_id(), "\n";

// Hold the claim until the test closes our stdin, at most 60 s.
stream_set_timeout(STDIN, 60);
stream_get_contents(STDIN);

manager::adhoc_task_complete($task);
echo "released\n";
