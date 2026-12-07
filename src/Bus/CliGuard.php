<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Bus;

use LogicException;

/**
 * Refuses to run outside a CLI script.
 *
 * A web request must not switch the Moodle user, and `\core\cron::setup_user()`
 * refuses a normal request.
 *
 * @internal
 */
final class CliGuard
{
    /**
     * @throws LogicException outside a script that defines `CLI_SCRIPT`
     */
    public static function require(string $what): void
    {
        if (!self::isCli()) {
            throw new LogicException(sprintf('%s runs only in a CLI script.', $what));
        }
    }

    /**
     * Whether the process is a Moodle CLI script (`CLI_SCRIPT` true).
     */
    public static function isCli(): bool
    {
        return filter_var(defined('CLI_SCRIPT') ? constant('CLI_SCRIPT') : false, FILTER_VALIDATE_BOOLEAN);
    }
}
