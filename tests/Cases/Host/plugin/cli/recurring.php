<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_cases\app\Kernel;
use Middag\Moodle\Bus\RecurringCommandCli;

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

require_once __DIR__ . '/../lib.php';

exit(RecurringCommandCli::run(Kernel::class, $argv));
