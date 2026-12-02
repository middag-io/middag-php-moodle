<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      Michael Meneses <michael@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Exception;

use Middag\Framework\Exception\MiddagAuthorizationException;
use Middag\Moodle\Http\MoodleExceptionRenderer;

/**
 * Raised by the controller bases when the CSRF token (the Moodle sesskey) of a
 * non-idempotent request is absent or wrong.
 *
 * An authorization refusal (403) like any other; its own type only lets
 * {@see MoodleExceptionRenderer} show a browser Moodle's
 * sesskey page instead of the generic permission page.
 *
 * @internal
 */
final class InvalidSesskeyException extends MiddagAuthorizationException {}
