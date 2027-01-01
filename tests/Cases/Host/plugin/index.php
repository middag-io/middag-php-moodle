<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_cases\app\Kernel;

require_once __DIR__ . '/../../config.php';

require_once __DIR__ . '/lib.php';

Kernel::handle();
