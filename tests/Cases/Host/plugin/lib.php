<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use core\check\check;
use local_cases\app\Kernel;
use Middag\Moodle\Runtime\MoodleStartCheck;

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

// The library of this checkout: the installation of the site makes the link.
require_once __DIR__ . '/vendor/autoload.php';

/**
 * The line of the plugin in the page of the checks of Moodle: it says if the plugin starts.
 *
 * @return list<check>
 */
function local_cases_status_checks(): array
{
    return [new MoodleStartCheck(Kernel::class)];
}
