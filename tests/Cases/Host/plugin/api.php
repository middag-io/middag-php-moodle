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

// The entry with no session: who calls has a web service token.

define('NO_MOODLE_COOKIES', true);

require_once __DIR__ . '/../../config.php';

require_once __DIR__ . '/lib.php';

Kernel::handle();
