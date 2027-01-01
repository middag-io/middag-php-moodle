<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2027 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Exception;

use Middag\Framework\Exception\MiddagInfrastructureException;

/**
 * Raised when the current user is asked for while an administrator is logged
 * in as another user (`\core\session\manager::is_loggedinas()`).
 *
 * Work dispatched under a login-as is sent with both names and the limit of
 * the entry. This is thrown when that limit cannot be kept: it cannot be read,
 * or the code stamped a user by hand without it.
 *
 * @api
 */
final class LoginAsDispatchException extends MiddagInfrastructureException {}
