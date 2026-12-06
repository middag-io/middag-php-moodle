<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use local_fixturetwo\app\Kernel;

// Cookieless entry of the fixture: a request is authenticated by a web
// service token of a service the product accepts, never by a session.

define('NO_MOODLE_COOKIES', true);

require_once __DIR__ . '/../../config.php';

require_once __DIR__ . '/lib.php';

Kernel::handle();
