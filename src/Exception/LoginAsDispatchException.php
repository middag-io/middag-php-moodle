<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Exception;

use Middag\Framework\Exception\MiddagInfrastructureException;

/**
 * Raised when the current user is asked for while an administrator is logged
 * in as another user (`\core\session\manager::is_loggedinas()`).
 *
 * Work dispatched to run later would run as the user logged in as, with a
 * full session and without the course limit a login-as has, so the user
 * context refuses to name one: nothing is sent (MDL-027, item 5b). Dispatching
 * asynchronous work under login-as is not supported.
 *
 * @api
 */
final class LoginAsDispatchException extends MiddagInfrastructureException {}
