<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Http\Security;

// A test process cannot set a session id once it has printed: this answers the
// id a test names, and PHP's own otherwise.
if (!\function_exists(__NAMESPACE__ . '\session_id')) {
    function session_id(): false|string
    {
        return $GLOBALS['__middag_test_php_session_id'] ?? \session_id();
    }
}
